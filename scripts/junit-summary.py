#!/usr/bin/env python3
"""Turns the JUnit report of PHPUnit into a Markdown test report (job summary of the test job in ci.yml).

    python3 scripts/junit-summary.py junit.xml >> "$GITHUB_STEP_SUMMARY"

Totals, every failed or errored test with its message, the skipped tests and the ten slowest tests. Standard library
only, and no checks: write permission needed (unlike the test-report actions that create a check run).
"""

import sys
import xml.etree.ElementTree as ET


def main(path):
    try:
        root = ET.parse(path).getroot()
    except (OSError, ET.ParseError) as error:
        print(f"## Test report\n\nNo usable JUnit report ({error}): the tests did not run to the end, see the log.")
        return 0

    cases = []
    for case in root.iter("testcase"):
        outcome, message = "passed", ""
        for kind in ("failure", "error", "skipped"):
            node = case.find(kind)
            if node is not None:
                outcome = "skipped" if kind == "skipped" else "failed"
                message = (node.get("message") or node.text or "").strip().splitlines()[0:1]
                message = message[0][:200] if message else ""
                break
        name = case.get("class") or case.get("classname") or ""
        cases.append({
            "name": f"{name.rsplit(chr(92), 1)[-1]}::{case.get('name')}",
            "time": float(case.get("time") or 0),
            "outcome": outcome,
            "message": message,
        })

    failed = [case for case in cases if case["outcome"] == "failed"]
    skipped = [case for case in cases if case["outcome"] == "skipped"]
    assertions = sum(int(suite.get("assertions") or 0) for suite in root.findall("testsuite"))
    duration = sum(float(suite.get("time") or 0) for suite in root.findall("testsuite"))
    verdict = f"{len(failed)} FAILED" if failed else "all green"

    lines = [f"## Test report: {verdict}", "",
             "| Tests | Passed | Failed | Skipped | Assertions | Duration |", "|---|---|---|---|---|---|",
             f"| {len(cases)} | {len(cases) - len(failed) - len(skipped)} | {len(failed)} | {len(skipped)} | "
             f"{assertions} | {duration:.1f} s |", ""]
    if failed:
        lines += ["### Failed", "", "| Test | Message |", "|---|---|"]
        lines += [f"| `{case['name']}` | {case['message'].replace('|', '/')} |" for case in failed]
        lines.append("")
    if skipped:
        lines += ["<details><summary>Skipped tests</summary>", ""]
        lines += [f"- `{case['name']}` {case['message']}" for case in skipped]
        lines += ["", "</details>", ""]
    lines += ["<details><summary>Ten slowest tests</summary>", "", "| Test | Time |", "|---|---|"]
    lines += [f"| `{case['name']}` | {case['time']:.2f} s |"
              for case in sorted(cases, key=lambda case: case["time"], reverse=True)[:10]]
    lines += ["", "</details>"]
    print("\n".join(lines))
    return 0


if __name__ == "__main__":
    sys.exit(main(sys.argv[1] if len(sys.argv) > 1 else "junit.xml"))
