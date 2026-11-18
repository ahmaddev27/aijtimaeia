"""Check a backlog JSON file before it is synced to GitHub (offline, no network).

Checks the structure, keys, ordering, labels, estimates, dependencies and issue bodies. With --srs it also
checks that every requirement reference exists in the SRS and that every SRS requirement is covered by at
least one issue.

Usage: python validate_backlog.py <backlog.json> [--srs <SRS.md>]
Exit code 1 when there are errors; warnings alone do not fail.
"""
import json
import re
import sys
from collections import Counter, defaultdict

from srs_requirements import extract_requirements

KEY_PATTERN = re.compile(r"^M(\d)-(\d{2})$")
REQUIRED_SECTIONS = ["## الهدف", "## نطاق العمل", "## معايير القبول", "## ملاحظات تقنية"]
# These sections and the key marker are added by github_backlog.py; a body that already has them would repeat them.
GENERATED_SECTIONS = ["## الاعتماديات", "## مراجع المتطلبات", "## التقدير", "مفتاح المهمة في الخطة"]
ISSUE_FIELDS = {"key": str, "milestone": str, "title": str, "labels": list, "estimate_days": (int, float),
                "depends_on": list, "srs_refs": list, "body": str}
MAX_TITLE_LENGTH = 120


class Report:
    def __init__(self):
        self.errors, self.warnings = [], []

    def error(self, message):
        self.errors.append(message)

    def warn(self, message):
        self.warnings.append(message)


def check_milestones(backlog, report):
    keys = [milestone.get("key") for milestone in backlog["milestones"]]
    for key, count in Counter(keys).items():
        if count > 1:
            report.error(f"milestone {key} appears {count} times")
    for milestone in backlog["milestones"]:
        if not re.fullmatch(r"M\d", str(milestone.get("key"))):
            report.error(f"milestone key {milestone.get('key')!r} is not like M0")
        if not str(milestone.get("title", "")).strip() or not str(milestone.get("goal", "")).strip():
            report.error(f"milestone {milestone.get('key')}: title and goal are required")
        if not isinstance(milestone.get("days"), (int, float)) or milestone["days"] <= 0:
            report.error(f"milestone {milestone.get('key')}: days must be a positive number")


def check_fields(issue, report):
    valid = True
    for name, expected in ISSUE_FIELDS.items():
        if not isinstance(issue.get(name), expected) or isinstance(issue.get(name), bool):
            report.error(f"{issue.get('key', '?')}: field «{name}» is missing or has the wrong type")
            valid = False
    return valid


def check_order(issues, milestone_order, report):
    """Issues must be grouped by milestone in milestone order and numbered 01, 02, ... inside each one."""
    last_milestone_index, expected_number = -1, {}
    for issue in issues:
        match = KEY_PATTERN.match(issue["key"])
        if not match:
            report.error(f"key {issue['key']!r} is not like M1-03")
            continue
        milestone = f"M{match.group(1)}"
        if milestone != issue["milestone"]:
            report.error(f"{issue['key']}: key prefix does not match milestone {issue['milestone']}")
        if milestone not in milestone_order:
            report.error(f"{issue['key']}: unknown milestone {milestone}")
            continue
        if milestone_order[milestone] < last_milestone_index:
            report.error(f"{issue['key']}: comes after a later milestone; keep issues grouped in milestone order")
        last_milestone_index = milestone_order[milestone]
        expected = expected_number.get(milestone, 1)
        if int(match.group(2)) != expected:
            report.error(f"{issue['key']}: expected {milestone}-{expected:02d} here")
        expected_number[milestone] = int(match.group(2)) + 1


def check_labels(issue, report):
    prefixes = Counter(label.split(":", 1)[0] for label in issue["labels"])
    if prefixes["type"] != 1:
        report.error(f"{issue['key']}: needs exactly one type:* label")
    if prefixes["priority"] != 1:
        report.error(f"{issue['key']}: needs exactly one priority:* label")
    if prefixes["area"] < 1:
        report.error(f"{issue['key']}: needs at least one area:* label")
    unknown = set(prefixes) - {"type", "priority", "area"}
    if unknown:
        report.error(f"{issue['key']}: unknown label groups {sorted(unknown)}")


def check_estimates(backlog, report):
    totals = defaultdict(float)
    for issue in backlog["issues"]:
        days = issue["estimate_days"]
        if days <= 0 or (days * 2) != int(days * 2):
            report.error(f"{issue['key']}: estimate {days} must be a positive multiple of 0.5")
        totals[issue["milestone"]] += days
    for milestone in backlog["milestones"]:
        total = totals.get(milestone["key"], 0)
        if total != milestone["days"]:
            report.error(f"{milestone['key']}: issue estimates add up to {total:g} days, milestone says {milestone['days']:g}")


def check_dependencies(issues, report):
    position = {issue["key"]: index for index, issue in enumerate(issues)}
    for index, issue in enumerate(issues):
        for dependency in issue["depends_on"]:
            if dependency not in position:
                report.error(f"{issue['key']}: depends on unknown key {dependency}")
            elif position[dependency] >= index:
                report.error(f"{issue['key']}: depends on {dependency}, which is not earlier in the backlog")


def check_body(issue, report):
    body = issue["body"]
    positions = [body.find(section) for section in REQUIRED_SECTIONS]
    for section, found in zip(REQUIRED_SECTIONS, positions):
        if found < 0:
            report.error(f"{issue['key']}: body has no «{section}» section")
    present = [found for found in positions if found >= 0]
    if present != sorted(present):
        report.error(f"{issue['key']}: sections are not in the order {' / '.join(REQUIRED_SECTIONS)}")
    acceptance = body.split("## معايير القبول", 1)[-1].split("\n## ", 1)[0]
    if "- [ ]" not in acceptance:
        report.error(f"{issue['key']}: acceptance criteria need at least one «- [ ]» checklist item")
    for section in GENERATED_SECTIONS:
        if section in body:
            report.error(f"{issue['key']}: body must not contain «{section}»; the sync script adds it")


def check_titles(issues, report):
    for title, count in Counter(issue["title"] for issue in issues).items():
        if count > 1:
            report.error(f"title used {count} times: {title}")
    for issue in issues:
        if len(issue["title"]) > MAX_TITLE_LENGTH:
            report.warn(f"{issue['key']}: title is longer than {MAX_TITLE_LENGTH} characters")


def check_srs_coverage(issues, srs_path, report):
    with open(srs_path, encoding="utf-8") as handle:
        requirements = [requirement for requirement, _ in extract_requirements(handle.read())]
    for requirement, count in Counter(requirements).items():
        if count > 1:
            report.error(f"SRS defines {requirement} {count} times")
    defined, referenced = set(requirements), set()
    for issue in issues:
        for ref in issue["srs_refs"]:
            if ref not in defined:
                report.error(f"{issue['key']}: reference {ref} is not defined in the SRS")
            referenced.add(ref)
        if not issue["srs_refs"]:
            report.warn(f"{issue['key']}: no SRS references")
    for requirement in sorted(defined - referenced):
        report.error(f"SRS requirement {requirement} is not covered by any issue")
    return len(defined)


def validate(backlog, srs_path):
    report = Report()
    if not isinstance(backlog.get("milestones"), list) or not isinstance(backlog.get("issues"), list):
        report.error("top level needs «milestones» and «issues» lists")
        return report, 0
    check_milestones(backlog, report)
    if not all([check_fields(issue, report) for issue in backlog["issues"]]):
        return report, 0
    issues = backlog["issues"]
    for key, count in Counter(issue["key"] for issue in issues).items():
        if count > 1:
            report.error(f"key {key} appears {count} times")
    check_order(issues, {milestone["key"]: index for index, milestone in enumerate(backlog["milestones"])}, report)
    for issue in issues:
        check_labels(issue, report)
        check_body(issue, report)
    check_estimates(backlog, report)
    check_dependencies(issues, report)
    check_titles(issues, report)
    requirements = check_srs_coverage(issues, srs_path, report) if srs_path else 0
    return report, requirements


def main(argv):
    srs_path = None
    if "--srs" in argv:
        index = argv.index("--srs")
        srs_path = argv[index + 1]
        argv = argv[:index] + argv[index + 2:]
    if len(argv) != 1:
        raise SystemExit(__doc__)
    with open(argv[0], encoding="utf-8") as handle:
        backlog = json.load(handle)

    report, requirements = validate(backlog, srs_path)
    for warning in report.warnings:
        print(f"warning: {warning}")
    for error in report.errors:
        print(f"error: {error}")
    per_milestone = Counter(issue.get("milestone") for issue in backlog.get("issues", []))
    days = sum(issue.get("estimate_days", 0) for issue in backlog.get("issues", []))
    print(f"{len(backlog.get('issues', []))} issues, {days:g} days, per milestone {dict(per_milestone)}"
          + (f", {requirements} SRS requirements" if srs_path else ""))
    print(f"{len(report.errors)} errors, {len(report.warnings)} warnings")
    sys.exit(1 if report.errors else 0)


if __name__ == "__main__":
    sys.stdout.reconfigure(encoding="utf-8")
    main(sys.argv[1:])
