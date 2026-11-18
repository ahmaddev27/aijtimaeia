"""Convert the Arabic Markdown SRS into a right-to-left Word document.

Usage: python md_to_docx.py <in.md> <out.docx>

Only python-docx and the standard library are used. Word cannot render
Mermaid, so state and ER diagrams become Arabic tables instead.
"""
from __future__ import annotations

import argparse
import re
import sys
from dataclasses import dataclass, field, replace
from pathlib import Path

from docx import Document
from docx.document import Document as DocumentObject
from docx.opc.constants import RELATIONSHIP_TYPE as RT
from docx.oxml import OxmlElement
from docx.oxml.ns import qn
from docx.shared import Cm, Pt, Twips

# --------------------------------------------------------------------------
# Constants
# --------------------------------------------------------------------------

FONT = "Arial"
MONO = "Consolas"
BODY_PT = 11
TABLE_PT = 10
CONTENT_WIDTH_DXA = 9638  # A4 width 11906 minus 2 x 2 cm margins
ACCENT = "1F3864"
MUTED = "595959"
HEADER_FILL = "D9E2F3"
CODE_FILL = "F2F2F2"
LINK_COLOR = "0563C1"
LRM = "\N{LEFT-TO-RIGHT MARK}"

DIAGRAM_NOTE = "المخطط الكامل متوفر في النسخة الإلكترونية للوثيقة على GitHub."
START_LABEL, END_LABEL = "البداية", "النهاية"

HEADING_SPECS = {  # word level -> (size pt, space before pt, space after pt)
    1: (18, 18, 8), 2: (14, 14, 6), 3: (12, 10, 4), 4: (11, 8, 3),
}

PPR_ORDER = [
    "pStyle", "keepNext", "keepLines", "pageBreakBefore", "framePr",
    "widowControl", "numPr", "suppressLineNumbers", "pBdr", "shd", "tabs",
    "suppressAutoHyphens", "bidi", "spacing", "ind", "contextualSpacing",
    "jc", "outlineLvl", "rPr",
]
TBLPR_ORDER = [
    "tblStyle", "tblpPr", "tblOverlap", "bidiVisual", "tblStyleRowBandSize",
    "tblStyleColBandSize", "tblW", "jc", "tblCellSpacing", "tblInd",
    "tblBorders", "shd", "tblLayout", "tblCellMar", "tblLook",
]
TRPR_ORDER = ["cantSplit", "trHeight", "tblHeader", "jc"]
SETTINGS_AFTER_UPDATE_FIELDS = [
    "hdrShapeDefaults", "footnotePr", "endnotePr", "compat", "docVars",
    "rsids", "mathPr", "attachedSchema", "themeFontLang", "clrSchemeMapping",
]

ER_TOKENS_LEFT = {"||": "واحد", "|o": "صفر أو واحد", "}o": "متعدد", "}|": "واحد أو أكثر"}
ER_TOKENS_RIGHT = {"||": "واحد", "o|": "صفر أو واحد", "o{": "متعدد", "|{": "واحد أو أكثر"}
ER_VERBS_AR = {
    "contains": "يحتوي على", "locates": "يحدد موقع", "main task of": "مهمة رئيسية لـ",
    "holds": "يشغل", "groups": "يجمع", "has alias": "له اسم بديل",
    "subject of": "موضوع", "reported under": "تُسجَّل تحته", "numbers": "يرقّم",
    "copied into": "تُنسخ قيمه إلى", "reads": "يقرأ", "traced by": "يُتتبَّع بواسطة",
    "raises": "يُصدر", "flagged by": "يُشار إليه بواسطة", "assigned": "يُسند إليه",
    "grants": "يمنح", "granted directly": "يُمنح مباشرة", "creates": "ينشئ",
    "resolves": "يحلّ", "causes": "يُنتج",
}

# Latin words, ids, numbers, file names and units: kept in LTR runs.
LATIN_RE = re.compile(r"[A-Za-z0-9](?:[A-Za-z0-9_.\-/:@#%+\\]*[A-Za-z0-9_%+])?")
INLINE_RE = re.compile(
    r"\*\*(?P<bold>.+?)\*\*|`(?P<code>[^`]+)`|\[(?P<label>[^\]]+)\]\((?P<url>[^)\s]+)\)"
)
ESCAPE_RE = re.compile(r"\\([\\`*_{}\[\]()#+\-.!|])")
HEADING_RE = re.compile(r"^(#{1,6})\s+(.*?)\s*$")
RULE_RE = re.compile(r"^\s*([-*_])(\s*\1){2,}\s*$")
BULLET_RE = re.compile(r"^(\s*)[-*+]\s+(.*)$")
NUMBERED_RE = re.compile(r"^(\s*)(\d+)[.)]\s+(.*)$")
SEPARATOR_CELL_RE = re.compile(r"^:?-{3,}:?$")


# --------------------------------------------------------------------------
# Block model and Markdown parsing
# --------------------------------------------------------------------------

@dataclass
class Heading:
    level: int
    text: str


@dataclass
class Paragraph:
    text: str


@dataclass
class ListItem:
    depth: int
    marker: str
    text: str


@dataclass
class Table:
    rows: list[list[str]]


@dataclass
class Code:
    lang: str
    lines: list[str]


@dataclass
class Quote:
    text: str


@dataclass
class Rule:
    pass


Block = Heading | Paragraph | ListItem | Table | Code | Quote | Rule


def strip_comments(line: str, in_comment: bool) -> tuple[str, bool]:
    """Remove HTML comments from one line, tracking multi-line comments."""
    out = []
    pos = 0
    while pos < len(line):
        if in_comment:
            end = line.find("-->", pos)
            if end < 0:
                return "".join(out), True
            pos, in_comment = end + 3, False
            continue
        start = line.find("<!--", pos)
        if start < 0:
            out.append(line[pos:])
            break
        out.append(line[pos:start])
        pos, in_comment = start + 4, True
    return "".join(out), in_comment


def split_table_row(line: str) -> list[str]:
    body = line.strip()
    body = body[1:] if body.startswith("|") else body
    body = body[:-1] if body.endswith("|") and not body.endswith("\\|") else body
    cells = re.split(r"(?<!\\)\|", body)
    return [c.strip().replace("\\|", "|") for c in cells]


def is_separator_row(cells: list[str]) -> bool:
    return bool(cells) and all(SEPARATOR_CELL_RE.match(c) for c in cells)


def build_table(lines: list[str]) -> Table:
    rows = [split_table_row(line) for line in lines]
    rows = [r for r in rows if not is_separator_row(r)]
    width = max(len(r) for r in rows)
    return Table([r + [""] * (width - len(r)) for r in rows])


class MarkdownParser:
    """Line-oriented parser for the Markdown subset used by the SRS."""

    def __init__(self, text: str) -> None:
        self.lines = text.splitlines()
        self.blocks: list[Block] = []
        self.pending: list[str] = []
        self.in_comment = False
        self.pos = 0

    def parse(self) -> list[Block]:
        while self.pos < len(self.lines):
            line = self.next_line()
            if line.strip().startswith("```"):
                self.flush()
                self.blocks.append(self.read_fence(line.strip()[3:].strip()))
            else:
                self.parse_line(line)
        self.flush()
        return self.blocks

    def next_line(self) -> str:
        raw = self.lines[self.pos]
        self.pos += 1
        line, self.in_comment = strip_comments(raw, self.in_comment)
        return line.rstrip()

    def read_fence(self, lang: str) -> Code:
        body = []
        while self.pos < len(self.lines):
            raw = self.lines[self.pos].rstrip()
            self.pos += 1
            if raw.strip().startswith("```"):
                break
            body.append(raw)
        return Code(lang, body)

    def parse_line(self, line: str) -> None:
        if not line.strip():
            return self.flush()
        if (m := HEADING_RE.match(line)):
            return self.add_block(Heading(len(m.group(1)), m.group(2)))
        if RULE_RE.match(line):
            return self.add_block(Rule())
        if line.lstrip().startswith("|"):
            return self.collect_table(line)
        if line.startswith(">"):
            return self.add_quote(line)
        if self.add_list_item(line):
            return
        self.continue_text(line)

    def add_block(self, block: Block) -> None:
        self.flush()
        self.blocks.append(block)

    def flush(self) -> None:
        if self.pending:
            self.blocks.append(Paragraph(" ".join(self.pending)))
            self.pending = []

    def collect_table(self, first: str) -> None:
        rows = [first]
        while self.pos < len(self.lines) and self.lines[self.pos].lstrip().startswith("|"):
            rows.append(self.lines[self.pos])
            self.pos += 1
        self.add_block(build_table(rows))

    def add_quote(self, line: str) -> None:
        text = re.sub(r"^>\s?", "", line)
        if self.blocks and isinstance(self.blocks[-1], Quote) and not self.pending:
            self.blocks[-1].text += " " + text
        else:
            self.add_block(Quote(text))

    def add_list_item(self, line: str) -> bool:
        if (m := BULLET_RE.match(line)):
            indent, marker, text = len(m.group(1)), None, m.group(2)
        elif (m := NUMBERED_RE.match(line)):
            indent, marker, text = len(m.group(1)), f"{m.group(2)}.", m.group(3)
        else:
            return False
        self.add_block(ListItem(indent // 2, marker or "", checkbox_text(text)))
        return True

    def continue_text(self, line: str) -> None:
        last = self.blocks[-1] if self.blocks else None
        if isinstance(last, ListItem) and not self.pending and line.startswith(" "):
            last.text += " " + line.strip()
        else:
            self.pending.append(line.strip())


def checkbox_text(text: str) -> str:
    return re.sub(r"^\[( |x|X)\]\s+", lambda m: "☐ " if m.group(1) == " " else "☒ ", text)


# --------------------------------------------------------------------------
# Inline Markdown
# --------------------------------------------------------------------------

@dataclass(frozen=True)
class Span:
    text: str
    bold: bool = False
    code: bool = False
    url: str | None = None


def parse_inline(text: str, bold: bool = False) -> list[Span]:
    spans, pos = [], 0
    for m in INLINE_RE.finditer(text):
        spans.append(Span(unescape(text[pos:m.start()]), bold))
        spans.extend(spans_for_match(m, bold))
        pos = m.end()
    spans.append(Span(unescape(text[pos:]), bold))
    return [s for s in spans if s.text]


def spans_for_match(m: re.Match, bold: bool) -> list[Span]:
    if m.group("bold") is not None:
        return parse_inline(m.group("bold"), True)
    if m.group("code") is not None:
        return [Span(m.group("code"), bold, code=True)]
    return [Span(m.group("label"), bold, url=m.group("url"))]


def unescape(text: str) -> str:
    return ESCAPE_RE.sub(r"\1", text)


def split_scripts(text: str) -> list[tuple[str, bool]]:
    """Split text into (segment, is_latin) pieces so each gets the right direction."""
    parts, pos = [], 0
    for m in LATIN_RE.finditer(text):
        if m.start() > pos:
            parts.append((text[pos:m.start()], False))
        parts.append((m.group(), True))
        pos = m.end()
    if pos < len(text):
        parts.append((text[pos:], False))
    return parts


# --------------------------------------------------------------------------
# Low-level OOXML helpers
# --------------------------------------------------------------------------

def element(tag: str, **attrs: str):
    el = OxmlElement(f"w:{tag}")
    for name, value in attrs.items():
        el.set(qn(f"w:{name}"), value)
    return el


def insert_ordered(parent, child, order: list[str]) -> None:
    """Insert child respecting the schema sequence; replaces an existing twin."""
    name = child.tag.split("}")[1]
    for existing in parent.findall(qn(f"w:{name}")):
        parent.remove(existing)
    later = order[order.index(name) + 1:]
    parent.insert_element_before(child, *[f"w:{t}" for t in later])


@dataclass(frozen=True)
class RunStyle:
    bold: bool = False
    size: float = BODY_PT
    color: str | None = None
    mono: bool = False
    shade: str | None = None
    underline: bool = False


def make_rpr(style: RunStyle, *, latin: bool = False, rtl: bool = False):
    """Build a run-properties element; children follow the schema order."""
    rpr = OxmlElement("w:rPr")
    font = MONO if style.mono and latin else FONT
    rpr.append(element("rFonts", ascii=font, hAnsi=font, cs=font, eastAsia=font))
    if style.bold:
        rpr.extend([element("b"), element("bCs")])
    if style.color:
        rpr.append(element("color", val=style.color))
    half_points = str(int(style.size * 2))
    rpr.extend([element("sz", val=half_points), element("szCs", val=half_points)])
    if style.underline:
        rpr.append(element("u", val="single"))
    if style.shade:
        rpr.append(element("shd", val="clear", color="auto", fill=style.shade))
    if rtl:
        rpr.append(element("rtl"))
    rpr.append(element("lang", val="en-US", bidi="ar-SA"))
    return rpr


def make_run(text: str, style: RunStyle, *, latin: bool, rtl: bool):
    run = OxmlElement("w:r")
    run.append(make_rpr(style, latin=latin, rtl=rtl))
    for index, piece in enumerate(text.split("	")):
        if index:
            run.append(OxmlElement("w:tab"))
        node = OxmlElement("w:t")
        node.set(qn("xml:space"), "preserve")
        node.text = piece
        run.append(node)
    return run


def replace_rpr(owner, style: RunStyle) -> None:
    """Swap the rPr of a style or docDefaults so theme fonts cannot leak in."""
    rpr = owner.get_or_add_rPr() if hasattr(owner, "get_or_add_rPr") else owner
    for child in list(rpr):
        rpr.remove(child)
    rpr.extend(list(make_rpr(style, rtl=False)))


# --------------------------------------------------------------------------
# Paragraph building
# --------------------------------------------------------------------------

@dataclass
class ParaFormat:
    style: str | None = None
    align: str | None = None  # "center" only; start-alignment is the RTL default
    left: int | None = None  # twips, measured from the start (right) edge
    hanging: int | None = None
    before: float | None = None
    after: float | None = None
    keep_next: bool = False
    page_break_before: bool = False
    shade: str | None = None
    border_bottom: bool = False
    bidi: bool = True
    tab_at: int | None = None


def apply_format(par, fmt: ParaFormat) -> None:
    pf = par.paragraph_format
    if fmt.style:
        par.style = fmt.style
    if fmt.before is not None:
        pf.space_before = Pt(fmt.before)
    if fmt.after is not None:
        pf.space_after = Pt(fmt.after)
    if fmt.left is not None:
        pf.left_indent = Twips(fmt.left)
    if fmt.hanging:
        pf.first_line_indent = Twips(-fmt.hanging)
    pf.keep_with_next = fmt.keep_next or None
    pf.page_break_before = fmt.page_break_before or None
    apply_direct_properties(par._p.get_or_add_pPr(), fmt)


def apply_direct_properties(ppr, fmt: ParaFormat) -> None:
    """Properties python-docx has no API for: bidi, shading, border, tabs, jc."""
    if fmt.bidi:
        insert_ordered(ppr, element("bidi"), PPR_ORDER)
    if fmt.align == "center":
        insert_ordered(ppr, element("jc", val="center"), PPR_ORDER)
    if fmt.shade:
        insert_ordered(ppr, element("shd", val="clear", color="auto", fill=fmt.shade), PPR_ORDER)
    if fmt.border_bottom:
        border = element("pBdr")
        border.append(element("bottom", val="single", sz="6", space="1", color="A6A6A6"))
        insert_ordered(ppr, border, PPR_ORDER)
    if fmt.tab_at:
        tabs = element("tabs")
        tabs.append(element("tab", val="left", pos=str(fmt.tab_at)))
        insert_ordered(ppr, tabs, PPR_ORDER)


def add_hyperlink(par, url: str, runs: list) -> None:
    link = OxmlElement("w:hyperlink")
    link.set(qn("r:id"), par.part.relate_to(url, RT.HYPERLINK, is_external=True))
    link.set(qn("w:history"), "1")
    link.extend(runs)
    par._p.append(link)


def span_runs(span: Span, base: RunStyle) -> list:
    style = replace(base, bold=base.bold or span.bold)
    if span.code:
        style = replace(style, mono=True, shade=CODE_FILL)
    if span.url:
        style = replace(style, color=LINK_COLOR, underline=True)
    runs = []
    for segment, is_latin in split_scripts(span.text):
        rtl = not is_latin
        runs.append(make_run(segment, style, latin=is_latin, rtl=rtl))
    return runs


def add_inline(par, text: str, base: RunStyle = RunStyle()) -> None:
    for span in parse_inline(text):
        runs = span_runs(span, base)
        if span.url:
            add_hyperlink(par, span.url, runs)
        else:
            par._p.extend(runs)


def add_field(par, instruction: str, placeholder: str, style: RunStyle) -> None:
    """Insert a complex field (TOC, PAGE) with a visible placeholder result."""
    def field_char(kind: str):
        run = OxmlElement("w:r")
        run.append(element("fldChar", fldCharType=kind))
        return run

    instr = OxmlElement("w:r")
    node = OxmlElement("w:instrText")
    node.set(qn("xml:space"), "preserve")
    node.text = f" {instruction} "
    instr.append(node)
    shown = make_run(placeholder, style, latin=False, rtl=True)
    par._p.extend([field_char("begin"), instr, field_char("separate"), shown, field_char("end")])


# --------------------------------------------------------------------------
# Mermaid conversion
# --------------------------------------------------------------------------

def mermaid_kind(lines: list[str]) -> str:
    for line in lines:
        if line.strip() and not line.strip().startswith("%%"):
            return line.strip().split()[0]
    return ""


def state_rows(lines: list[str]) -> list[list[str]]:
    aliases = {}
    rows = []
    for line in lines[1:]:
        if (m := re.match(r'\s*state\s+"([^"]+)"\s+as\s+(\w+)', line)):
            aliases[m.group(2)] = m.group(1)
        elif (m := re.match(r"\s*(\[\*\]|\w+)\s*-->\s*(\[\*\]|\w+)\s*(?::\s*(.*))?$", line)):
            rows.append([m.group(1), m.group(2), (m.group(3) or "").strip()])

    def name(token: str, fallback: str) -> str:
        return fallback if token == "[*]" else aliases.get(token, token)

    return [[name(a, START_LABEL), name(b, END_LABEL), label] for a, b, label in rows]


def er_cardinality(left: str, right: str) -> str:
    return f"{ER_TOKENS_LEFT.get(left, left)} إلى {ER_TOKENS_RIGHT.get(right, right)}"


def er_rows(lines: list[str]) -> list[list[str]]:
    pattern = re.compile(r'\s*(\w+)\s+(\S\S)--(\S\S)\s+(\w+)\s*(?::\s*"?([^"]*)"?)?\s*$')
    rows = []
    for line in lines[1:]:
        if (m := pattern.match(line)):
            verb = (m.group(5) or "").strip()
            rows.append([m.group(1), er_cardinality(m.group(2), m.group(3)),
                         m.group(4), ER_VERBS_AR.get(verb, verb)])
    return rows


DIAGRAM_TABLES = {
    "stateDiagram-v2": (["من", "إلى", "الحدث/الشرط"], state_rows),
    "stateDiagram": (["من", "إلى", "الحدث/الشرط"], state_rows),
    "erDiagram": (["الجدول", "العلاقة", "الجدول", "الوصف"], er_rows),
}


def diagram_blocks(code: Code) -> list[Block | None]:
    """Return the table (if the diagram type is known) followed by the note marker."""
    spec = DIAGRAM_TABLES.get(mermaid_kind(code.lines))
    if spec is None:
        return [None]
    header, extractor = spec
    rows = extractor(code.lines)
    return [Table([header] + rows), None] if rows else [None]


# --------------------------------------------------------------------------
# Document writer
# --------------------------------------------------------------------------

@dataclass
class DocumentWriter:
    doc: DocumentObject
    title: str = ""
    first_heading_done: bool = field(default=False)

    # -- setup ---------------------------------------------------------------

    def setup(self) -> None:
        self.setup_page()
        self.setup_styles()
        self.doc.settings.element.insert_element_before(
            element("updateFields", val="true"),
            *[f"w:{t}" for t in SETTINGS_AFTER_UPDATE_FIELDS],
        )
        self.fix_template_zoom()

    def fix_template_zoom(self) -> None:
        # python-docx's default template writes <w:zoom> without w:percent, which the OOXML schema requires.
        zoom = self.doc.settings.element.find(qn("w:zoom"))
        if zoom is not None and zoom.get(qn("w:percent")) is None:
            zoom.set(qn("w:percent"), "100")

    def setup_page(self) -> None:
        section = self.doc.sections[0]
        section.page_width, section.page_height = Cm(21), Cm(29.7)
        section.left_margin = section.right_margin = Cm(2)
        section.top_margin, section.bottom_margin = Cm(2.3), Cm(2)
        section.header_distance = section.footer_distance = Cm(1.0)
        section.different_first_page_header_footer = True
        section._sectPr.insert_element_before(
            element("bidi"), "w:rtlGutter", "w:docGrid", "w:printerSettings")

    def setup_styles(self) -> None:
        styles = self.doc.styles
        defaults = styles.element.find(qn("w:docDefaults")).find(qn("w:rPrDefault"))
        replace_rpr(defaults.find(qn("w:rPr")), RunStyle())
        normal = styles["Normal"]
        replace_rpr(normal.element, RunStyle())
        insert_ordered(normal.element.get_or_add_pPr(), element("bidi"), PPR_ORDER)
        normal.paragraph_format.space_after = Pt(6)
        normal.paragraph_format.line_spacing = 1.25
        for level, (size, before, after) in HEADING_SPECS.items():
            self.setup_heading_style(level, size, before, after)

    def setup_heading_style(self, level: int, size: float, before: float, after: float) -> None:
        style = self.doc.styles[f"Heading {level}"]
        replace_rpr(style.element, RunStyle(bold=True, size=size, color=ACCENT))
        insert_ordered(style.element.get_or_add_pPr(), element("bidi"), PPR_ORDER)
        style.paragraph_format.space_before = Pt(before)
        style.paragraph_format.space_after = Pt(after)
        style.paragraph_format.keep_with_next = True

    def setup_header_footer(self) -> None:
        section = self.doc.sections[0]
        header = section.header.paragraphs[0]
        apply_format(header, ParaFormat(align="center", border_bottom=True))
        add_inline(header, self.title, RunStyle(size=9, color=MUTED))
        footer = section.footer.paragraphs[0]
        apply_format(footer, ParaFormat(align="center"))
        add_field(footer, "PAGE", "1", RunStyle(size=10, color=MUTED))

    # -- cover and TOC -------------------------------------------------------

    def write_cover(self, title: str, subtitle: str, metadata: list[Block]) -> None:
        self.add_text(title, ParaFormat(align="center", before=140, after=14),
                      RunStyle(bold=True, size=26, color=ACCENT))
        self.add_text(subtitle, ParaFormat(align="center", after=40),
                      RunStyle(size=16, color=MUTED))
        for block in metadata:
            self.write_block(block)

    def write_toc(self) -> None:
        self.add_text("فهرس المحتويات", ParaFormat(page_break_before=True, after=10),
                      RunStyle(bold=True, size=18, color=ACCENT))
        par = self.doc.add_paragraph()
        apply_format(par, ParaFormat())
        add_field(par, 'TOC \\o "1-3" \\h \\z \\u',
                  "لتحديث الفهرس: انقر بزر الماوس الأيمن هنا ثم اختر تحديث الحقل.",
                  RunStyle(color=MUTED))

    # -- generic blocks ------------------------------------------------------

    def add_text(self, text: str, fmt: ParaFormat, style: RunStyle = RunStyle()):
        par = self.doc.add_paragraph()
        apply_format(par, fmt)
        add_inline(par, text, style)
        return par

    def write_block(self, block: Block | None) -> None:
        handlers = {
            Heading: self.write_heading, Paragraph: self.write_paragraph,
            ListItem: self.write_list_item, Table: self.write_table,
            Code: self.write_code, Quote: self.write_quote, Rule: self.write_rule,
        }
        if block is None:
            self.add_text(DIAGRAM_NOTE, ParaFormat(before=2, after=10),
                          RunStyle(size=9.5, color=MUTED))
        else:
            handlers[type(block)](block)

    def write_heading(self, block: Heading) -> None:
        level = min(max(block.level - 1, 1), 4)
        size = HEADING_SPECS[level][0]
        fmt = ParaFormat(style=f"Heading {level}",
                         page_break_before=not self.first_heading_done)
        self.first_heading_done = True
        self.add_text(block.text, fmt, RunStyle(bold=True, size=size, color=ACCENT))

    def write_paragraph(self, block: Paragraph) -> None:
        self.add_text(block.text, ParaFormat())

    def write_list_item(self, block: ListItem) -> None:
        bullets = ["•", "◦", "▪"]
        marker = block.marker or bullets[min(block.depth, 2)]
        left = 360 * (block.depth + 1) + 360
        par = self.doc.add_paragraph()
        apply_format(par, ParaFormat(left=left, hanging=360, after=2, tab_at=left))
        # The marker is an LTR run; LRM keeps a trailing period beside its digit.
        par._p.append(make_run(f"{marker}{LRM}\t", RunStyle(), latin=True, rtl=False))
        add_inline(par, block.text)

    def write_quote(self, block: Quote) -> None:
        self.add_text(block.text, ParaFormat(left=360, shade=CODE_FILL),
                      RunStyle(color=MUTED))

    def write_rule(self, _block: Rule) -> None:
        self.add_text("", ParaFormat(border_bottom=True, after=6), RunStyle(size=4))

    def write_code(self, block: Code) -> None:
        if block.lang == "mermaid":
            for item in diagram_blocks(block):
                self.write_block(item)
            return
        for line in block.lines or [""]:
            par = self.doc.add_paragraph()
            apply_format(par, ParaFormat(shade=CODE_FILL, bidi=False, after=0))
            par._p.append(make_run(line or " ", RunStyle(mono=True, size=9.5),
                                   latin=True, rtl=False))
        self.add_text("", ParaFormat(after=4), RunStyle(size=4))

    # -- tables --------------------------------------------------------------

    def write_table(self, block: Table) -> None:
        rows = block.rows
        table = self.doc.add_table(rows=len(rows), cols=len(rows[0]))
        table.style = "Table Grid"
        widths = column_widths(rows)
        self.format_table(table, widths)
        for r, row in enumerate(rows):
            self.format_row(table.rows[r], header=(r == 0))
            for c, text in enumerate(row):
                self.fill_cell(table.cell(r, c), text, header=(r == 0), width=widths[c])
        self.add_text("", ParaFormat(after=4), RunStyle(size=4))

    def format_table(self, table, widths: list[int]) -> None:
        tbl_pr = table._tbl.tblPr
        borders = element("tblBorders")
        for side in ("top", "left", "bottom", "right", "insideH", "insideV"):
            borders.append(element(side, val="single", sz="4", space="0", color="A6A6A6"))
        margins = element("tblCellMar")
        for side, value in (("top", "50"), ("left", "90"), ("bottom", "50"), ("right", "90")):
            margins.append(element(side, w=value, type="dxa"))
        for child in (element("bidiVisual"), element("tblW", w=str(sum(widths)), type="dxa"),
                      borders, element("tblLayout", type="fixed"), margins):
            insert_ordered(tbl_pr, child, TBLPR_ORDER)
        for grid_col, width in zip(table._tbl.tblGrid.findall(qn("w:gridCol")), widths):
            grid_col.set(qn("w:w"), str(width))

    def format_row(self, row, *, header: bool) -> None:
        tr_pr = row._tr.get_or_add_trPr()
        insert_ordered(tr_pr, element("cantSplit"), TRPR_ORDER)
        if header:
            insert_ordered(tr_pr, element("tblHeader"), TRPR_ORDER)

    def fill_cell(self, cell, text: str, *, header: bool, width: int) -> None:
        cell.width = Twips(width)
        if header:
            cell._tc.get_or_add_tcPr().append(
                element("shd", val="clear", color="auto", fill=HEADER_FILL))
        par = cell.paragraphs[0]
        apply_format(par, ParaFormat(after=0))
        add_inline(par, text, RunStyle(bold=header, size=TABLE_PT))


def column_widths(rows: list[list[str]]) -> list[int]:
    """Share the page width in proportion to content length, within sane limits."""
    weights = [min(max(max(len(row[c]) for row in rows), 6), 40) for c in range(len(rows[0]))]
    total = sum(weights)
    return [int(CONTENT_WIDTH_DXA * w / total) for w in weights]


# --------------------------------------------------------------------------
# Orchestration
# --------------------------------------------------------------------------

def split_cover(blocks: list[Block]) -> tuple[str, str, list[Block], list[Block]]:
    """Take title (#), subtitle (##) and the metadata up to the first rule."""
    title = subtitle = ""
    index = 0
    if blocks and isinstance(blocks[0], Heading) and blocks[0].level == 1:
        title, index = blocks[0].text, 1
    if index < len(blocks) and isinstance(blocks[index], Heading) and blocks[index].level == 2:
        subtitle, index = blocks[index].text, index + 1
    metadata = []
    while index < len(blocks) and not isinstance(blocks[index], (Rule, Heading)):
        metadata.append(blocks[index])
        index += 1
    if index < len(blocks) and isinstance(blocks[index], Rule):
        index += 1
    return title, subtitle, metadata, blocks[index:]


def build_document(markdown: str) -> DocumentObject:
    title, subtitle, metadata, body = split_cover(MarkdownParser(markdown).parse())
    writer = DocumentWriter(Document(), title=title)
    writer.setup()
    writer.write_cover(title, subtitle, metadata)
    writer.write_toc()
    for block in body:
        writer.write_block(block)
    writer.setup_header_footer()
    writer.doc.core_properties.title = title
    writer.doc.core_properties.language = "ar-SA"
    return writer.doc


def convert(source: Path, target: Path) -> None:
    document = build_document(source.read_text(encoding="utf-8"))
    target.parent.mkdir(parents=True, exist_ok=True)
    document.save(target)


def main(argv: list[str] | None = None) -> int:
    parser = argparse.ArgumentParser(description="Convert an Arabic Markdown SRS to RTL DOCX.")
    parser.add_argument("source", type=Path)
    parser.add_argument("target", type=Path)
    args = parser.parse_args(argv)
    if not args.source.is_file():
        print(f"Input file not found: {args.source}", file=sys.stderr)
        return 1
    convert(args.source, args.target)
    print(f"Wrote {args.target}")
    return 0


if __name__ == "__main__":
    sys.exit(main())
