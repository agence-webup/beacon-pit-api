#!/usr/bin/env python3
"""Pipeline health and DORA metrics, read from the GitHub API (standard library only).

    GH_TOKEN=... python3 scripts/ci-metrics.py --repo agence-webup/beacon-pit-api --out-dir metrics

Writes metrics.md (also printed) and metrics.json in --out-dir. Run every week by .github/workflows/metrics.yml;
the definitions and limits are in the README ("Qualité, monitoring et métriques DORA").
"""

import argparse
import json
import math
import os
import re
import statistics
import sys
import urllib.error
import urllib.request
from collections import Counter, defaultdict
from datetime import datetime, timedelta, timezone

API = os.environ.get("GITHUB_API_URL", "https://api.github.com")
CI_WORKFLOW = "ci.yml"
RELEASE_WORKFLOW = "docker-release.yml"
RELEASE_TAG = re.compile(r"^release-")
# A release followed this soon by another one made of fixes counts as a failed change.
HOTFIX_DELAY = timedelta(hours=48)
HOTFIX_MESSAGE = re.compile(r"^(fix|hotfix|revert)\b", re.IGNORECASE)
FAILED = {"failure", "startup_failure", "timed_out"}


def api(path, token):
    request = urllib.request.Request(
        path if path.startswith("http") else f"{API}{path}",
        headers={
            "Accept": "application/vnd.github+json",
            "Authorization": f"Bearer {token}",
            "X-GitHub-Api-Version": "2022-11-28",
            "User-Agent": "ci-metrics",
        },
    )
    with urllib.request.urlopen(request, timeout=30) as response:
        link = response.headers.get("Link", "")
        return json.load(response), link


def paginate(path, token, key=None):
    url = path
    while url:
        data, link = api(url, token)
        yield from (data[key] if key else data)
        match = re.search(r'<([^>]+)>;\s*rel="next"', link)
        url = match.group(1) if match else None


def parse(value):
    return datetime.fromisoformat(value.replace("Z", "+00:00")) if value else None


def hours(delta):
    return round(delta.total_seconds() / 3600, 1)


def percentile(values, share):
    if not values:
        return None
    ordered = sorted(values)
    return ordered[max(0, math.ceil(share * len(ordered)) - 1)]


def median(values):
    return round(statistics.median(values), 1) if values else None


def fmt_hours(value):
    if value is None:
        return "n/a"
    return f"{value} h" if value < 48 else f"{value} h ({round(value / 24, 1)} j)"


def fmt_minutes(value):
    return "n/a" if value is None else f"{value} min"


def ci_runs(repo, token, since):
    runs = []
    path = f"/repos/{repo}/actions/workflows/{CI_WORKFLOW}/runs?per_page=100&created=>={since:%Y-%m-%d}"
    for run in paginate(path, token, "workflow_runs"):
        if run["status"] != "completed":
            continue
        jobs = list(paginate(f"/repos/{repo}/actions/runs/{run['id']}/jobs?per_page=100", token, "jobs"))
        runs.append({
            "id": run["id"],
            "event": run["event"],
            "branch": run["head_branch"],
            "conclusion": run["conclusion"],
            "created": parse(run["created_at"]),
            "started": parse(run.get("run_started_at") or run["created_at"]),
            "updated": parse(run["updated_at"]),
            "url": run["html_url"],
            "jobs": {job["name"]: job["conclusion"] for job in jobs},
        })
    return sorted(runs, key=lambda run: run["created"])


def pipeline_kpis(runs):
    decided = [run for run in runs if run["conclusion"] in FAILED | {"success"}]
    succeeded = [run for run in decided if run["conclusion"] == "success"]
    durations = [(run["updated"] - run["started"]).total_seconds() / 60 for run in succeeded]

    by_event = defaultdict(Counter)
    for run in decided:
        by_event[run["event"]]["failed" if run["conclusion"] in FAILED else "success"] += 1

    # A job can fail while the run stays green (the audit has continue-on-error outside the daily run).
    by_job = defaultdict(Counter)
    for run in runs:
        for name, conclusion in run["jobs"].items():
            if conclusion in ("success", "failure"):
                by_job[name][conclusion] += 1

    return {
        "runs": len(runs),
        "decided_runs": len(decided),
        "success_rate": round(100 * len(succeeded) / len(decided), 1) if decided else None,
        "cancelled": sum(run["conclusion"] == "cancelled" for run in runs),
        "duration_median_min": round(statistics.median(durations), 1) if durations else None,
        "duration_p90_min": round(percentile(durations, 0.9), 1) if durations else None,
        "by_event": {event: dict(counts) for event, counts in sorted(by_event.items())},
        "by_job": {name: dict(counts) for name, counts in sorted(by_job.items())},
    }


def recovery_times(runs):
    """MTTR on main: from the first red run of a job to the next run where that same job is green."""
    main_runs = [run for run in runs if run["branch"] == "main" and run["event"] in ("push", "schedule")]
    incidents = []
    open_since = {}
    for run in main_runs:
        for name, conclusion in run["jobs"].items():
            if conclusion == "failure" and name not in open_since:
                open_since[name] = run
            elif conclusion == "success" and name in open_since:
                start = open_since.pop(name)
                incidents.append({
                    "job": name,
                    "failed_at": start["updated"].isoformat(),
                    "restored_at": run["updated"].isoformat(),
                    "hours": hours(run["updated"] - start["updated"]),
                    "failed_run": start["url"],
                })
    still_open = [{"job": name, "failed_at": run["updated"].isoformat(), "failed_run": run["url"]}
                  for name, run in open_since.items()]
    return incidents, still_open


def releases(repo, token):
    """One entry per release-* tag: its Docker release run and the commits it shipped."""
    tags = [tag for tag in paginate(f"/repos/{repo}/tags?per_page=100", token) if RELEASE_TAG.match(tag["name"])]
    runs = {}
    for run in paginate(f"/repos/{repo}/actions/workflows/{RELEASE_WORKFLOW}/runs?per_page=100", token, "workflow_runs"):
        if run["event"] == "push" and run["status"] == "completed":
            runs.setdefault(run["head_branch"], run)  # newest first: keep the last attempt

    entries = []
    for tag in tags:
        commit, _ = api(f"/repos/{repo}/commits/{tag['commit']['sha']}", token)
        run = runs.get(tag["name"])
        entries.append({
            "tag": tag["name"],
            "sha": tag["commit"]["sha"],
            "commit_date": parse(commit["commit"]["committer"]["date"]),
            "released_at": parse(run["updated_at"]) if run else None,
            "run_conclusion": run["conclusion"] if run else None,
            "run_url": run["html_url"] if run else None,
        })
    entries.sort(key=lambda entry: entry["released_at"] or entry["commit_date"])

    for previous, entry in zip([None] + entries[:-1], entries):
        entry["commits"] = []
        if previous is None:
            continue  # no earlier release to compare with: lead time unknown
        compare, _ = api(f"/repos/{repo}/compare/{previous['sha']}...{entry['sha']}", token)
        entry["commits"] = [{
            "sha": commit["sha"][:7],
            "date": parse(commit["commit"]["author"]["date"]),
            "message": commit["commit"]["message"].splitlines()[0],
        } for commit in compare["commits"]]

    return entries


def dora(window_releases, all_releases, incidents, days):
    deployed = [entry for entry in window_releases if entry["run_conclusion"] == "success"]

    lead_first, lead_all = [], []
    for entry in deployed:
        if entry["commits"] and entry["released_at"]:
            ages = [hours(entry["released_at"] - commit["date"]) for commit in entry["commits"]]
            lead_first.append(max(ages))
            lead_all.extend(ages)

    failed_changes = []
    for index, entry in enumerate(all_releases):
        if entry not in window_releases:
            continue
        reason = None
        if entry["run_conclusion"] in FAILED:
            reason = "release pipeline failed"
        elif index + 1 < len(all_releases):
            following = all_releases[index + 1]
            if (entry["released_at"] and following["released_at"]
                    and following["released_at"] - entry["released_at"] <= HOTFIX_DELAY
                    and any(HOTFIX_MESSAGE.match(commit["message"]) for commit in following["commits"])):
                reason = f"fixed by {following['tag']} within 48 h"
        if reason:
            failed_changes.append({"tag": entry["tag"], "reason": reason})

    durations = [incident["hours"] for incident in incidents]
    return {
        "deployments": len(deployed),
        "deployments_per_week": round(len(deployed) / (days / 7), 2),
        "lead_time_median_h_per_commit": median(lead_all),
        "lead_time_median_h_first_commit": median(lead_first),
        "change_failure_rate": round(100 * len(failed_changes) / len(window_releases), 1) if window_releases else None,
        "failed_changes": failed_changes,
        "mttr_median_h": median(durations),
        "mttr_max_h": max(durations) if durations else None,
        "incidents": len(incidents),
    }


def report(repo, now, windows, release_list, open_incidents):
    lines = [f"# Pipeline and DORA metrics: {repo}", "", f"Computed {now:%Y-%m-%d %H:%M} UTC.", ""]

    lines += ["## DORA", "", "| Metric | " + " | ".join(f"{days} days" for days in windows) + " |",
              "|---|" + "---|" * len(windows)]
    rows = [
        ("Deployment frequency (successful `release-*` images)",
         lambda d: f"{d['deployments']} ({d['deployments_per_week']}/week)"),
        ("Lead time for changes, median per commit", lambda d: fmt_hours(d["lead_time_median_h_per_commit"])),
        ("Lead time, oldest commit of each release (median)", lambda d: fmt_hours(d["lead_time_median_h_first_commit"])),
        ("Change failure rate", lambda d: "n/a" if d["change_failure_rate"] is None else f"{d['change_failure_rate']} %"),
        ("Time to restore main (median / max)",
         lambda d: f"{fmt_hours(d['mttr_median_h'])} / {fmt_hours(d['mttr_max_h'])} ({d['incidents']} incidents)"),
    ]
    for label, cell in rows:
        lines.append(f"| {label} | " + " | ".join(cell(windows[days]["dora"]) for days in windows) + " |")

    lines += ["", "## CI pipeline (`ci.yml`)", "", "| KPI | " + " | ".join(f"{days} days" for days in windows) + " |",
              "|---|" + "---|" * len(windows)]
    kpi_rows = [
        ("Completed runs", lambda k: str(k["runs"])),
        ("Success rate (excluding cancelled)", lambda k: "n/a" if k["success_rate"] is None else f"{k['success_rate']} %"),
        ("Duration of a green run, median", lambda k: fmt_minutes(k["duration_median_min"])),
        ("Duration of a green run, p90", lambda k: fmt_minutes(k["duration_p90_min"])),
    ]
    for label, cell in kpi_rows:
        lines.append(f"| {label} | " + " | ".join(cell(windows[days]["pipeline"]) for days in windows) + " |")

    widest = max(windows)
    pipeline = windows[widest]["pipeline"]
    lines += ["", f"### Failures by trigger ({widest} days)", "", "| Trigger | Green | Red |", "|---|---|---|"]
    for event, counts in pipeline["by_event"].items():
        lines.append(f"| {event} | {counts.get('success', 0)} | {counts.get('failed', 0)} |")
    lines += ["", f"### Failures by job ({widest} days)", "", "| Job | Green | Red | Failure rate |", "|---|---|---|---|"]
    for name, counts in pipeline["by_job"].items():
        total = counts.get("success", 0) + counts.get("failure", 0)
        rate = round(100 * counts.get("failure", 0) / total, 1) if total else 0
        lines.append(f"| {name} | {counts.get('success', 0)} | {counts.get('failure', 0)} | {rate} % |")

    lines += ["", "## Releases", "", "| Tag | Image pushed | Pipeline | Commits shipped |", "|---|---|---|---|"]
    for entry in release_list:
        released = entry["released_at"].strftime("%Y-%m-%d %H:%M") if entry["released_at"] else "no run"
        shipped = len(entry["commits"]) if entry["commits"] else "first release (no baseline)"
        lines.append(f"| {entry['tag']} | {released} | {entry['run_conclusion'] or 'n/a'} | {shipped} |")

    if open_incidents:
        lines += ["", "## Still red on main", ""]
        lines += [f"- `{incident['job']}` since {incident['failed_at'][:16]} ({incident['failed_run']})"
                  for incident in open_incidents]

    lines += ["", "Small sample: with a handful of releases, one release moves every DORA figure. "
              "Read the trend from week to week (artifact history), not a single value."]
    return "\n".join(lines) + "\n"


def serialise(value):
    if isinstance(value, datetime):
        return value.isoformat()
    raise TypeError(type(value))


def main():
    parser = argparse.ArgumentParser(description=__doc__.splitlines()[0])
    parser.add_argument("--repo", default=os.environ.get("GITHUB_REPOSITORY"))
    parser.add_argument("--windows", default="30,90", help="comma-separated window lengths in days")
    parser.add_argument("--out-dir", default="metrics")
    args = parser.parse_args()
    token = os.environ.get("GH_TOKEN") or os.environ.get("GITHUB_TOKEN")
    if not args.repo or not token:
        sys.exit("Set --repo (or GITHUB_REPOSITORY) and GH_TOKEN (or GITHUB_TOKEN).")

    now = datetime.now(timezone.utc)
    days_list = sorted({int(days) for days in args.windows.split(",")})
    oldest = now - timedelta(days=max(days_list))

    try:
        runs = ci_runs(args.repo, token, oldest)
        all_releases = releases(args.repo, token)
    except urllib.error.HTTPError as error:
        sys.exit(f"GitHub API error {error.code}: {error.read().decode()[:300]}")

    windows = {}
    for days in days_list:
        since = now - timedelta(days=days)
        window_runs = [run for run in runs if run["created"] >= since]
        incidents, _ = recovery_times(window_runs)
        window_releases = [entry for entry in all_releases
                           if (entry["released_at"] or entry["commit_date"]) >= since]
        windows[days] = {
            "pipeline": pipeline_kpis(window_runs),
            "dora": dora(window_releases, all_releases, incidents, days),
            "incidents": incidents,
        }
    _, open_incidents = recovery_times(runs)

    markdown = report(args.repo, now, windows, all_releases, open_incidents)
    os.makedirs(args.out_dir, exist_ok=True)
    with open(os.path.join(args.out_dir, "metrics.md"), "w") as handle:
        handle.write(markdown)
    with open(os.path.join(args.out_dir, "metrics.json"), "w") as handle:
        json.dump({"repo": args.repo, "computed_at": now, "windows": windows, "releases": all_releases,
                   "still_red_on_main": open_incidents}, handle, indent=2, default=serialise)
    print(markdown)


if __name__ == "__main__":
    main()
