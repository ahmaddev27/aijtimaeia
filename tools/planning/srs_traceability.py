"""Fill the SRS traceability matrix (between the TRACEABILITY markers) from the backlog.

Each requirement the SRS defines (see srs_requirements.py) becomes a row listing the issues whose srs_refs
include it. Issues that have a GitHub number link to it; the others show their key.
Safe to re-run: only the text between the markers is replaced.

Usage: python srs_traceability.py <SRS.md> <backlog.json>
"""
import json
import sys
from collections import defaultdict

from srs_requirements import TRACEABILITY_END as END
from srs_requirements import TRACEABILITY_START as START
from srs_requirements import extract_requirements


def issue_link(issue):
    return f"[#{issue['number']}]({issue['url']})" if issue.get("number") else f"`{issue['key']}`"


def build_matrix(requirements, issues):
    covering = defaultdict(list)
    for issue in issues:
        for ref in issue.get("srs_refs", []):
            covering[ref].append(issue)
    rows = []
    for requirement, title in requirements:
        links = "، ".join(issue_link(issue) for issue in covering[requirement]) or "—"
        escaped_title = title.replace("|", "\\|")
        rows.append(f"| {requirement} | {escaped_title} | {links} |")
    covered = sum(1 for requirement, _ in requirements if covering[requirement])
    summary = f"المتطلبات: {len(requirements)}، المربوطة بمهام: {covered}، غير المربوطة: {len(requirements) - covered}."
    return "\n".join(["| المتطلب | الوصف | المهام |", "|---|---|---|", *rows, "", summary])


def main(argv):
    if len(argv) != 2:
        raise SystemExit(__doc__)
    srs_path, backlog_path = argv
    with open(srs_path, encoding="utf-8") as handle:
        srs = handle.read()
    with open(backlog_path, encoding="utf-8") as handle:
        backlog = json.load(handle)
    if srs.count(START) != 1 or srs.count(END) != 1 or srs.index(START) > srs.index(END):
        raise SystemExit(f"{srs_path} must contain {START} followed by {END}, once each")

    matrix = build_matrix(extract_requirements(srs), backlog["issues"])
    before, rest = srs.split(START, 1)
    after = rest.split(END, 1)[1]
    with open(srs_path, "w", encoding="utf-8", newline="\n") as handle:
        handle.write(f"{before}{START}\n{matrix}\n{END}{after}")
    print(matrix.rsplit("\n", 1)[-1])


if __name__ == "__main__":
    sys.stdout.reconfigure(encoding="utf-8")
    main(sys.argv[1:])
