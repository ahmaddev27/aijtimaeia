"""Read requirement definitions from the SRS.

A requirement is defined either by a heading («#### FR-AUTH-01: الدخول باسم المستخدم») or by the first column
of a table row («| NFR-PERF-01 | البحث بالهوية | ... |»). The generated traceability matrix lists every
requirement again, so the text between its markers is ignored.
"""
import re

TRACEABILITY_START = "<!-- TRACEABILITY:START -->"
TRACEABILITY_END = "<!-- TRACEABILITY:END -->"
_REQUIREMENT_ID = r"((?:FR|NFR)-[A-Z0-9]+-\d{2})"
_HEADING = re.compile(rf"^#{{2,6}}\s+{_REQUIREMENT_ID}\s*:\s*(.+?)\s*$", re.MULTILINE)
_TABLE_ROW = re.compile(rf"^\|\s*{_REQUIREMENT_ID}\s*\|\s*([^|\n]+?)\s*\|", re.MULTILINE)


def without_traceability(text):
    if TRACEABILITY_START not in text or TRACEABILITY_END not in text:
        return text
    before, rest = text.split(TRACEABILITY_START, 1)
    return before + rest.split(TRACEABILITY_END, 1)[1]


def extract_requirements(text):
    """Return (requirement id, title) pairs in document order; duplicates are kept so callers can report them."""
    text = without_traceability(text)
    found = [(match.start(), match.group(1), match.group(2))
             for pattern in (_HEADING, _TABLE_ROW) for match in pattern.finditer(text)]
    return [(requirement, title) for _, requirement, title in sorted(found)]
