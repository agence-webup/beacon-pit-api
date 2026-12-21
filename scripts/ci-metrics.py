#!/usr/bin/env python3
"""Pipeline health and DORA metrics, read from the GitHub API (standard library only).

    GH_TOKEN=... python3 scripts/ci-metrics.py --repo agence-webup/beacon-pit-api --out-dir metrics

Writes in --out-dir:
  metrics.md      DORA and pipeline KPIs over the --windows (also printed), plus the 12-week trend table
  metrics.json    the same figures, and the weekly series, for any other tool (Grafana JSON datasource, spreadsheet)
  dashboard.html  self-contained dashboard (inline SVG charts, no script, no CDN): errors, durations, frequency, trends
  alert.json      whether an alert threshold is crossed, and why (read by the alert job of metrics.yml)
  alert.md        the body of the alert issue

Alert thresholds (environment variables):
  ALERT_MIN_SUCCESS_RATE  CI success rate over the last 7 days below this percentage raises the alert (default 80)
  ALERT_MAX_RED_HOURS     a job still red on main for longer than this many hours raises the alert (default 24)

Run every day by .github/workflows/metrics.yml; the definitions and limits are in the README
("Qualité, monitoring et métriques DORA").
"""

import argparse
import html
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
WEEKS = 12
ALERT_MIN_SUCCESS_RATE = float(os.environ.get("ALERT_MIN_SUCCESS_RATE") or 80)
ALERT_MAX_RED_HOURS = float(os.environ.get("ALERT_MAX_RED_HOURS") or 24)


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
    """MTTR on main (push, daily and post-merge runs): from the first red run of a job to the next run where that same job is green."""
    main_runs = [run for run in runs if run["branch"] == "main" and run["event"] in ("push", "schedule", "workflow_dispatch")]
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


def week_start(moment):
    day = moment.astimezone(timezone.utc).replace(hour=0, minute=0, second=0, microsecond=0)
    return day - timedelta(days=day.weekday())


def weekly_series(runs, release_list, now, weeks=WEEKS):
    """One entry per ISO week (Monday 00:00 UTC), oldest first; the current week is partial."""
    first = week_start(now) - timedelta(weeks=weeks - 1)
    series = []
    for index in range(weeks):
        start = first + timedelta(weeks=index)
        end = start + timedelta(weeks=1)
        week_runs = [run for run in runs if start <= run["created"] < end]
        decided = [run for run in week_runs if run["conclusion"] in FAILED | {"success"}]
        green = [run for run in decided if run["conclusion"] == "success"]
        durations = [(run["updated"] - run["started"]).total_seconds() / 60 for run in green]
        job_failures = Counter()
        for run in week_runs:
            for name, conclusion in run["jobs"].items():
                if conclusion == "failure":
                    job_failures[name] += 1
        deployments = [entry["tag"] for entry in release_list
                       if entry["run_conclusion"] == "success" and entry["released_at"]
                       and start <= entry["released_at"] < end]
        series.append({
            "week": f"{start:%G-W%V}",
            "start": start.date().isoformat(),
            "partial": end > now,
            "runs": len(week_runs),
            "success": len(green),
            "failed": len(decided) - len(green),
            "cancelled": sum(run["conclusion"] == "cancelled" for run in week_runs),
            "success_rate": round(100 * len(green) / len(decided), 1) if decided else None,
            "duration_median_min": median(durations),
            "job_failures": dict(sorted(job_failures.items())),
            "deployments": len(deployments),
            "deployed_tags": deployments,
        })
    return series


def alert_state(runs, open_incidents, now):
    """Thresholds of the alert job: a low success rate over 7 days, or a job left red on main."""
    recent = [run for run in runs if run["created"] >= now - timedelta(days=7)
              and run["conclusion"] in FAILED | {"success"}]
    rate = round(100 * sum(run["conclusion"] == "success" for run in recent) / len(recent), 1) if recent else None
    reasons = []
    if rate is not None and rate < ALERT_MIN_SUCCESS_RATE:
        failed = [run for run in recent if run["conclusion"] in FAILED]
        reasons.append(f"CI success rate over the last 7 days is {rate} % ({len(recent) - len(failed)}/{len(recent)} "
                       f"runs green), below the {ALERT_MIN_SUCCESS_RATE:g} % threshold. Latest red run: {failed[-1]['url']}")
    for incident in open_incidents:
        red_for = hours(now - datetime.fromisoformat(incident["failed_at"]))
        if red_for > ALERT_MAX_RED_HOURS:
            reasons.append(f"Job `{incident['job']}` has been red on main for {red_for} h (threshold "
                           f"{ALERT_MAX_RED_HOURS:g} h), since {incident['failed_at'][:16]} UTC: {incident['failed_run']}")
    return {
        "triggered": bool(reasons),
        "reasons": reasons,
        "success_rate_7d": rate,
        "runs_7d": len(recent),
        "thresholds": {"min_success_rate": ALERT_MIN_SUCCESS_RATE, "max_red_hours": ALERT_MAX_RED_HOURS},
    }


def alert_markdown(repo, now, state):
    lines = [f"The daily metrics run of {now:%Y-%m-%d %H:%M} UTC found the CI pipeline of `{repo}` outside its thresholds:", ""]
    lines += [f"- {reason}" for reason in state["reasons"]]
    lines += ["", "What to do: open the red run, fix the cause (or re-run it if the failure was transient), and check the "
              "dashboard of the metrics run for the trend. This issue is closed automatically by the next metrics run "
              "once every threshold is met again.", "",
              f"Thresholds: success rate over 7 days >= {state['thresholds']['min_success_rate']:g} %, no job red on main "
              f"for more than {state['thresholds']['max_red_hours']:g} h (ALERT_MIN_SUCCESS_RATE, ALERT_MAX_RED_HOURS in "
              "metrics.yml)."]
    return "\n".join(lines) + "\n"


def trend_markdown(series):
    lines = ["", f"## Trend, last {len(series)} weeks", "",
             "| Week | Runs | Green | Red | Success rate | Median green run | Deployments | Red jobs |",
             "|---|---|---|---|---|---|---|---|"]
    for week in series:
        label = week["week"] + (" (so far)" if week["partial"] else "")
        rate = "n/a" if week["success_rate"] is None else f"{week['success_rate']} %"
        jobs = ", ".join(f"{name} {count}" for name, count in week["job_failures"].items()) or "none"
        lines.append(f"| {label} | {week['runs']} | {week['success']} | {week['failed']} | {rate} | "
                     f"{fmt_minutes(week['duration_median_min'])} | {week['deployments']} | {jobs} |")
    return "\n".join(lines) + "\n"


# ---------------------------------------------------------------- HTML dashboard (inline SVG, no script)

CHART_W, CHART_H, PAD_L, PAD_B, PAD_T = 640, 200, 44, 34, 14


def _esc(value):
    return html.escape(str(value), quote=True)


def _frame(series, top, unit, svg_title):
    """Axis, recessive grid and week labels shared by every chart; returns (parts, x_of, y_of, slot width)."""
    plot_w, plot_h = CHART_W - PAD_L - 8, CHART_H - PAD_B - PAD_T
    slot = plot_w / len(series)
    top = top or 1

    def y_of(value):
        return PAD_T + plot_h - plot_h * value / top

    def x_of(index):
        return PAD_L + slot * index + slot / 2

    parts = [f'<svg viewBox="0 0 {CHART_W} {CHART_H}" role="img" aria-label="{_esc(svg_title)}">',
             f"<title>{_esc(svg_title)}</title>"]
    for step in range(5):
        value = top * step / 4
        y = y_of(value)
        parts.append(f'<line class="grid" x1="{PAD_L}" x2="{CHART_W - 8}" y1="{y:.1f}" y2="{y:.1f}"/>')
        parts.append(f'<text class="tick" x="{PAD_L - 6}" y="{y + 4:.1f}" text-anchor="end">'
                     f"{value:.0f}{unit}</text>")
    for index, week in enumerate(series):
        if index % 2 == len(series) % 2 or len(series) <= 8:
            parts.append(f'<text class="tick" x="{x_of(index):.1f}" y="{CHART_H - 12}" text-anchor="middle">'
                         f"{_esc(week['start'][5:])}</text>")
    return parts, x_of, y_of, slot


def _nice_top(values, minimum=1):
    top = max([value for value in values if value is not None] + [minimum])
    for step in (1, 2, 4, 5, 10, 20, 25, 50, 100, 200, 500):
        if top <= step * 4:
            return step * 4
    return math.ceil(top / 100) * 100


def chart_runs(series):
    """Stacked bars: green and red runs per week (frequency and errors)."""
    top = _nice_top([week["success"] + week["failed"] for week in series])
    parts, x_of, y_of, slot = _frame(series, top, "", "CI runs per week, green and red")
    width = min(28, slot * 0.6)
    for index, week in enumerate(series):
        x = x_of(index) - width / 2
        base = y_of(0)
        green_top = y_of(week["success"])
        red_top = y_of(week["success"] + week["failed"])
        tip = (f"Week of {week['start']}: {week['runs']} runs, {week['success']} green, {week['failed']} red, "
               f"{week['cancelled']} cancelled")
        parts.append(f"<g><title>{_esc(tip)}</title>")
        if week["success"]:
            parts.append(f'<rect class="ok" x="{x:.1f}" y="{green_top:.1f}" width="{width:.1f}" '
                         f'height="{max(base - green_top - (1 if week["failed"] else 0), 0):.1f}"/>')
        if week["failed"]:
            parts.append(f'<rect class="ko" x="{x:.1f}" y="{red_top:.1f}" width="{width:.1f}" '
                         f'height="{max(green_top - red_top - 1, 1):.1f}" rx="2"/>')
        parts.append(f'<rect class="hit" x="{x_of(index) - slot / 2:.1f}" y="{PAD_T}" width="{slot:.1f}" '
                     f'height="{base - PAD_T:.1f}"/></g>')
    parts.append("</svg>")
    return "".join(parts)


def chart_line(series, key, unit, title, threshold=None, fixed_top=None):
    """Line with markers for one weekly value (success rate, median duration)."""
    values = [week[key] for week in series]
    top = fixed_top or _nice_top(values)
    parts, x_of, y_of, slot = _frame(series, top, unit, title)
    if threshold is not None:
        y = y_of(threshold)
        parts.append(f'<line class="threshold" x1="{PAD_L}" x2="{CHART_W - 8}" y1="{y:.1f}" y2="{y:.1f}"/>'
                     f'<text class="tick" x="{CHART_W - 10}" y="{y - 4:.1f}" text-anchor="end">'
                     f"alert below {threshold:g}{unit}</text>")
    points = [(x_of(index), y_of(value)) for index, value in enumerate(values) if value is not None]
    if len(points) > 1:
        parts.append('<polyline class="line" points="' + " ".join(f"{x:.1f},{y:.1f}" for x, y in points) + '"/>')
    for index, value in enumerate(values):
        if value is None:
            continue
        tip = f"Week of {series[index]['start']}: {value}{unit}"
        parts.append(f'<g><title>{_esc(tip)}</title><circle class="dot" cx="{x_of(index):.1f}" '
                     f'cy="{y_of(value):.1f}" r="4"/><rect class="hit" x="{x_of(index) - slot / 2:.1f}" '
                     f'y="{PAD_T}" width="{slot:.1f}" height="{CHART_H - PAD_B - PAD_T}"/></g>')
    if points:  # direct label on the latest value only
        last_x, last_y = points[-1]
        latest = [value for value in values if value is not None][-1]
        parts.append(f'<text class="label" x="{last_x:.1f}" y="{last_y - 9:.1f}" text-anchor="middle">'
                     f"{latest}{unit}</text>")
    parts.append("</svg>")
    return "".join(parts)


def chart_bars(series, key, title):
    """Single-series bars (deployments per week)."""
    top = _nice_top([week[key] for week in series])
    parts, x_of, y_of, slot = _frame(series, top, "", title)
    width = min(28, slot * 0.6)
    for index, week in enumerate(series):
        value = week[key]
        tip = f"Week of {week['start']}: {value}" + (f" ({', '.join(week['deployed_tags'])})" if week.get("deployed_tags") else "")
        parts.append(f"<g><title>{_esc(tip)}</title>")
        if value:
            parts.append(f'<rect class="deploy" x="{x_of(index) - width / 2:.1f}" y="{y_of(value):.1f}" '
                         f'width="{width:.1f}" height="{y_of(0) - y_of(value):.1f}" rx="2"/>'
                         f'<text class="label" x="{x_of(index):.1f}" y="{y_of(value) - 5:.1f}" '
                         f'text-anchor="middle">{_esc(", ".join(week["deployed_tags"]))}</text>')
        parts.append(f'<rect class="hit" x="{x_of(index) - slot / 2:.1f}" y="{PAD_T}" width="{slot:.1f}" '
                     f'height="{y_of(0) - PAD_T:.1f}"/></g>')
    parts.append("</svg>")
    return "".join(parts)


def job_heatmap(series):
    """Table of red jobs per week: recurring failures stand out (sequential shade, number always written)."""
    jobs = sorted({name for week in series for name in week["job_failures"]})
    if not jobs:
        return "<p>No red job over the period.</p>"
    top = max(count for week in series for count in week["job_failures"].values())
    head = "".join(f"<th>{_esc(week['start'][5:])}</th>" for week in series)
    rows = []
    for name in jobs:
        cells = []
        for week in series:
            count = week["job_failures"].get(name, 0)
            level = 0 if not count else 1 + min(3, int(3 * count / top))
            cells.append(f'<td class="h{level}" title="{_esc(name)}, week of {week["start"]}: {count} red">'
                         f'{count or ""}</td>')
        rows.append(f"<tr><th scope=\"row\">{_esc(name)}</th>{''.join(cells)}</tr>")
    return (f'<div class="scroll"><table class="heat"><thead><tr><th>Job</th>{head}</tr></thead>'
            f'<tbody>{"".join(rows)}</tbody></table></div>')


DASHBOARD_CSS = """
:root{color-scheme:light;--surface:#fff;--page:#f6f6f4;--text:#191919;--muted:#666;--grid:#e4e4e0;
--ok:#257de0;--ko:#d03b3b;--deploy:#6a4ce2;--warn:#b26b00;--h1:#fde2e2;--h2:#f7a8a8;--h3:#e66a6a;--h4:#b42424}
@media (prefers-color-scheme:dark){:root{color-scheme:dark;--surface:#191919;--page:#111;--text:#efefef;
--muted:#9c9c9c;--grid:#333;--ok:#338ced;--ko:#eb6263;--deploy:#9887ef;--warn:#e0a030;
--h1:#4a2222;--h2:#7a2e2e;--h3:#b04040;--h4:#eb6263}}
body{margin:0;background:var(--page);color:var(--text);font:14px/1.45 system-ui,-apple-system,"Segoe UI",sans-serif}
main{max-width:1380px;margin:0 auto;padding:24px}
h1{font-size:22px;margin:0 0 4px}h2{font-size:16px;margin:0 0 10px}p.sub{color:var(--muted);margin:0 0 18px}
.tiles{display:grid;grid-template-columns:repeat(auto-fit,minmax(200px,1fr));gap:12px;margin-bottom:16px}
.tile,.card{background:var(--surface);border:1px solid var(--grid);border-radius:10px;padding:14px 16px}
.tile .k{color:var(--muted);font-size:12px}.tile .v{font-size:26px;font-weight:600;margin:2px 0}
.tile .n{color:var(--muted);font-size:12px}
.grid2{display:grid;grid-template-columns:repeat(auto-fit,minmax(520px,1fr));gap:12px;margin-bottom:12px}
svg{width:100%;height:auto;display:block}
svg .grid{stroke:var(--grid);stroke-width:1}svg .tick{fill:var(--muted);font-size:11px}
svg .label{fill:var(--text);font-size:11px;font-weight:600}
svg .ok{fill:var(--ok)}svg .ko{fill:var(--ko)}svg .deploy{fill:var(--deploy)}
svg .line{fill:none;stroke:var(--ok);stroke-width:2}svg .dot{fill:var(--ok);stroke:var(--surface);stroke-width:2}
svg .threshold{stroke:var(--warn);stroke-width:1.5;stroke-dasharray:5 4}
svg .hit{fill:transparent}svg g:hover .ok,svg g:hover .ko,svg g:hover .deploy,svg g:hover .dot{opacity:.75}
.legend{display:flex;gap:14px;color:var(--muted);font-size:12px;margin:6px 0 0}
.legend i{display:inline-block;width:10px;height:10px;border-radius:2px;margin-right:5px;vertical-align:-1px}
table{border-collapse:collapse;width:100%;font-size:13px}
th,td{border-bottom:1px solid var(--grid);padding:5px 8px;text-align:left}
td.num,th.num{text-align:right}
.scroll{overflow-x:auto}.heat{font-size:12px}.heat th{white-space:nowrap;padding:4px 5px}
.heat td{text-align:center;min-width:24px;padding:4px 5px}.heat .h1{background:var(--h1)}.heat .h2{background:var(--h2)}
.heat .h3{background:var(--h3);color:#fff}.heat .h4{background:var(--h4);color:#fff}
.alert{border-radius:10px;padding:12px 16px;margin-bottom:16px;border:1px solid}
.alert.on{border-color:var(--ko)}.alert.off{border-color:var(--ok)}
.alert strong{display:block;margin-bottom:4px}
.note{color:var(--muted);font-size:12px}
details{margin-top:8px}
"""


def render_html(repo, now, windows, series, release_list, open_incidents, state):
    widest = max(windows)
    narrow = min(windows)
    d = windows[narrow]["dora"]
    k = windows[narrow]["pipeline"]

    def tile(key, value, note):
        return f'<div class="tile"><div class="k">{_esc(key)}</div><div class="v">{_esc(value)}</div>' \
               f'<div class="n">{_esc(note)}</div></div>'

    cfr = "n/a" if d["change_failure_rate"] is None else f"{d['change_failure_rate']} %"
    tiles = "".join([
        tile("Deployment frequency", f"{d['deployments_per_week']}/week",
             f"{d['deployments']} release image(s) in {narrow} days"),
        tile("Lead time for changes", fmt_hours(d["lead_time_median_h_per_commit"]),
             "median, commit to published image"),
        tile("Change failure rate", cfr, f"{len(d['failed_changes'])} failed release(s) in {narrow} days"),
        tile("Time to restore (MTTR)", fmt_hours(d["mttr_median_h"]),
             f"median over {d['incidents']} incident(s) on main, {narrow} days"),
        tile("CI success rate", "n/a" if k["success_rate"] is None else f"{k['success_rate']} %",
             f"{k['decided_runs']} decided runs in {narrow} days"),
        tile("Green run duration", fmt_minutes(k["duration_median_min"]),
             f"median, p90 {fmt_minutes(k['duration_p90_min'])}"),
    ])

    if state["triggered"]:
        alert = ('<div class="alert on" role="alert"><strong>Alert raised</strong><ul>'
                 + "".join(f"<li>{_esc(reason)}</li>" for reason in state["reasons"]) + "</ul></div>")
    else:
        rate = "n/a" if state["success_rate_7d"] is None else f"{state['success_rate_7d']} %"
        alert = (f'<div class="alert off"><strong>No alert</strong>Success rate over 7 days: {_esc(rate)} '
                 f"({state['runs_7d']} runs); no job red on main for more than "
                 f"{state['thresholds']['max_red_hours']:g} h.</div>")

    dora_rows = []
    labels = [
        ("Deployment frequency", lambda x: f"{x['deployments']} ({x['deployments_per_week']}/week)"),
        ("Lead time for changes (median per commit)", lambda x: fmt_hours(x["lead_time_median_h_per_commit"])),
        ("Lead time, oldest commit of each release", lambda x: fmt_hours(x["lead_time_median_h_first_commit"])),
        ("Change failure rate", lambda x: "n/a" if x["change_failure_rate"] is None else f"{x['change_failure_rate']} %"),
        ("Time to restore main (median / max)",
         lambda x: f"{fmt_hours(x['mttr_median_h'])} / {fmt_hours(x['mttr_max_h'])} ({x['incidents']} incidents)"),
    ]
    for label, cell in labels:
        dora_rows.append(f"<tr><th scope=\"row\">{_esc(label)}</th>"
                         + "".join(f"<td>{_esc(cell(windows[days]['dora']))}</td>" for days in windows) + "</tr>")
    dora_head = "".join(f"<th>{days} days</th>" for days in windows)

    incidents = windows[widest]["incidents"]
    incident_rows = "".join(
        f"<tr><td>{_esc(item['job'])}</td><td>{_esc(item['failed_at'][:16].replace('T', ' '))}</td>"
        f"<td>{_esc(item['restored_at'][:16].replace('T', ' '))}</td><td class=\"num\">{_esc(fmt_hours(item['hours']))}</td>"
        f"<td><a href=\"{_esc(item['failed_run'])}\">run</a></td></tr>" for item in incidents)
    incident_rows += "".join(
        f"<tr><td>{_esc(item['job'])}</td><td>{_esc(item['failed_at'][:16].replace('T', ' '))}</td>"
        f"<td><strong>still red</strong></td><td></td><td><a href=\"{_esc(item['failed_run'])}\">run</a></td></tr>"
        for item in open_incidents)

    release_rows = "".join(
        f"<tr><td>{_esc(entry['tag'])}</td><td>{_esc(entry['released_at'].strftime('%Y-%m-%d %H:%M') if entry['released_at'] else 'no run')}</td>"
        f"<td>{_esc(entry['run_conclusion'] or 'n/a')}</td><td class=\"num\">{_esc(len(entry['commits']) if entry['commits'] else 'first release')}</td></tr>"
        for entry in release_list)

    week_rows = "".join(
        f"<tr><td>{_esc(week['week'])}{' (so far)' if week['partial'] else ''}</td><td class=\"num\">{week['runs']}</td>"
        f"<td class=\"num\">{week['success']}</td><td class=\"num\">{week['failed']}</td>"
        f"<td class=\"num\">{'n/a' if week['success_rate'] is None else str(week['success_rate']) + ' %'}</td>"
        f"<td class=\"num\">{_esc(fmt_minutes(week['duration_median_min']))}</td><td class=\"num\">{week['deployments']}</td></tr>"
        for week in series)

    job_rows = "".join(
        f"<tr><td>{_esc(name)}</td><td class=\"num\">{counts.get('success', 0)}</td><td class=\"num\">{counts.get('failure', 0)}</td>"
        f"<td class=\"num\">{round(100 * counts.get('failure', 0) / max(1, counts.get('success', 0) + counts.get('failure', 0)), 1)} %</td></tr>"
        for name, counts in windows[widest]["pipeline"]["by_job"].items())

    return f"""<!DOCTYPE html>
<html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>CI/CD and DORA dashboard: {_esc(repo)}</title><style>{DASHBOARD_CSS}</style></head>
<body><main>
<h1>CI/CD and DORA dashboard</h1>
<p class="sub">{_esc(repo)}, computed {now:%Y-%m-%d %H:%M} UTC from the GitHub Actions API by scripts/ci-metrics.py.
Tiles cover the last {narrow} days; charts cover the last {len(series)} weeks (the last week is partial).</p>
{alert}
<div class="tiles">{tiles}</div>
<div class="grid2">
<div class="card"><h2>Frequency and errors: CI runs per week</h2>{chart_runs(series)}
<div class="legend"><span><i style="background:var(--ok)"></i>green</span><span><i style="background:var(--ko)"></i>red</span></div></div>
<div class="card"><h2>Trend: CI success rate per week</h2>{chart_line(series, "success_rate", "%", "CI success rate per week", ALERT_MIN_SUCCESS_RATE, 100)}</div>
<div class="card"><h2>Durations: median green run per week (minutes)</h2>{chart_line(series, "duration_median_min", " min", "Median duration of a green CI run per week")}</div>
<div class="card"><h2>DORA: deployments (release images) per week</h2>{chart_bars(series, "deployments", "Release images published per week")}</div>
</div>
<div class="grid2">
<div class="card"><h2>Errors by job and week (red runs of each job)</h2>{job_heatmap(series)}
<p class="note">A job can be red while its run stays green: the audit job does not block outside the daily run.</p></div>
<div class="card"><h2>Failures by job, last {widest} days</h2><table><thead><tr><th>Job</th><th class="num">Green</th><th class="num">Red</th><th class="num">Failure rate</th></tr></thead><tbody>{job_rows}</tbody></table></div>
</div>
<div class="grid2">
<div class="card"><h2>DORA metrics</h2><table><thead><tr><th>Metric</th>{dora_head}</tr></thead><tbody>{''.join(dora_rows)}</tbody></table>
<p class="note">Deployment = a release-* image published on ECR. Change failure = release whose pipeline failed, or followed within 48 h by a fix/hotfix/revert release. Restore = first red run of a job on main to its next green run. Small sample: one release moves every figure, read the trend.</p></div>
<div class="card"><h2>Incidents on main (time to restore), last {widest} days</h2><table><thead><tr><th>Job</th><th>Red since (UTC)</th><th>Green again</th><th class="num">Duration</th><th></th></tr></thead><tbody>{incident_rows or '<tr><td colspan="5">None</td></tr>'}</tbody></table></div>
</div>
<div class="grid2">
<div class="card"><h2>Weekly values (table view of the charts)</h2><table><thead><tr><th>Week</th><th class="num">Runs</th><th class="num">Green</th><th class="num">Red</th><th class="num">Success</th><th class="num">Median green run</th><th class="num">Deployments</th></tr></thead><tbody>{week_rows}</tbody></table></div>
<div class="card"><h2>Releases</h2><table><thead><tr><th>Tag</th><th>Image pushed (UTC)</th><th>Pipeline</th><th class="num">Commits shipped</th></tr></thead><tbody>{release_rows}</tbody></table></div>
</div>
</main></body></html>
"""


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
    # The weekly trend needs WEEKS full weeks, whatever the windows.
    oldest = min(now - timedelta(days=max(days_list)), week_start(now) - timedelta(weeks=WEEKS - 1))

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
    series = weekly_series(runs, all_releases, now)
    state = alert_state(runs, open_incidents, now)

    markdown = report(args.repo, now, windows, all_releases, open_incidents) + trend_markdown(series)
    os.makedirs(args.out_dir, exist_ok=True)
    outputs = {
        "metrics.md": markdown,
        "metrics.json": json.dumps({"repo": args.repo, "computed_at": now, "windows": windows, "weekly": series,
                                    "releases": all_releases, "still_red_on_main": open_incidents, "alert": state},
                                   indent=2, default=serialise),
        "dashboard.html": render_html(args.repo, now, windows, series, all_releases, open_incidents, state),
        "alert.json": json.dumps(state, indent=2),
        "alert.md": alert_markdown(args.repo, now, state),
    }
    for name, content in outputs.items():
        with open(os.path.join(args.out_dir, name), "w") as handle:
            handle.write(content)
    print(markdown)
    print("ALERT:" if state["triggered"] else "No alert.", *state["reasons"], sep="\n- " if state["triggered"] else " ")


if __name__ == "__main__":
    main()
