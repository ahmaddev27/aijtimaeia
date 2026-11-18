"""Build docs/milestones.xlsx (Arabic, RTL) from a backlog JSON that already has GitHub issue numbers.

Dates are live Excel formulas (WORKDAY.INTL) driven by the settings sheet, so changing the start date,
the weekend or the holidays reschedules every milestone. Task status is edited by hand in the sheet;
the live tracker remains the GitHub project board.

Usage: python build_milestones_xlsx.py <backlog.json> <out.xlsx>
"""
import json
import sys
from datetime import date

from openpyxl import Workbook
from openpyxl.formatting.rule import CellIsRule, DataBarRule, FormulaRule
from openpyxl.styles import Alignment, Border, Font, PatternFill, Side
from openpyxl.workbook.defined_name import DefinedName
from openpyxl.worksheet.datavalidation import DataValidation

REPO_URL = "https://github.com/ahmaddev27/aijtimaeia"
START_DATE = date(2026, 11, 18)
WEEKEND = "0000110"  # Monday..Sunday, 1 = day off → Friday and Saturday
HOLIDAY_ROWS = range(7, 37)

SETTINGS, MILESTONES, TASKS = "الإعدادات", "المراحل", "المهام"
STATUSES = ("لم تبدأ", "قيد التنفيذ", "منجزة")
TYPE_NAMES = {
    "type:feature": "ميزة", "type:infra": "بنية تحتية", "type:docs": "توثيق", "type:security": "أمان",
    "type:performance": "أداء", "type:test": "اختبارات", "type:bug": "خلل",
}
PRIORITY_NAMES = {"priority:critical": "حرج", "priority:high": "عالي", "priority:medium": "متوسط", "priority:low": "منخفض"}
AREA_NAMES = {
    "area:auth": "الدخول", "area:permissions": "الصلاحيات", "area:audit": "التدقيق", "area:import": "الاستيراد",
    "area:search": "الاستعلام", "area:persons": "الأشخاص", "area:case-study": "دراسة الحالة", "area:approval": "الاعتماد",
    "area:reports": "التقارير", "area:export": "التصدير", "area:admin": "الإدارة", "area:ui": "الواجهة",
    "area:pwa": "الموبايل", "area:database": "قاعدة البيانات", "area:cache-queue": "الكاش والطوابير", "area:devops": "النشر",
}

FONT = "Arial"
HEADER_FILL = PatternFill("solid", fgColor="1F4E79")
HEADER_FONT = Font(name=FONT, bold=True, color="FFFFFF", size=11)
BODY_FONT = Font(name=FONT, size=11)
INPUT_FONT = Font(name=FONT, size=11, color="0000FF")
LINK_FONT = Font(name=FONT, size=11, color="0563C1", underline="single")
TOTAL_FONT = Font(name=FONT, size=11, bold=True)
TOTAL_FILL = PatternFill("solid", fgColor="D9E1F2")
THIN = Side(style="thin", color="BFBFBF")
BORDER = Border(left=THIN, right=THIN, top=THIN, bottom=THIN)
DATE_FORMAT = "dd-mm-yyyy"


def labels_of(issue, prefix, names):
    return [names[label] for label in issue["labels"] if label.startswith(prefix) and label in names]


def style_header(sheet, headers, widths):
    for column, (header, width) in enumerate(zip(headers, widths), start=1):
        cell = sheet.cell(row=1, column=column, value=header)
        cell.font, cell.fill, cell.border = HEADER_FONT, HEADER_FILL, BORDER
        cell.alignment = Alignment(horizontal="center", vertical="center", wrap_text=True)
        sheet.column_dimensions[cell.column_letter].width = width
    sheet.row_dimensions[1].height = 32
    sheet.freeze_panes = "A2"
    sheet.sheet_view.rightToLeft = True


def style_body(sheet, first_row, last_row, last_column, centered=(), keep_font=()):
    for row in sheet.iter_rows(min_row=first_row, max_row=last_row, max_col=last_column):
        for cell in row:
            cell.border = BORDER
            if cell.column not in keep_font:
                cell.font = BODY_FONT
            is_centered = cell.column in centered
            cell.alignment = Alignment(horizontal="center" if is_centered else None, vertical="center", wrap_text=not is_centered)


def build_settings(workbook):
    sheet = workbook.active
    sheet.title = SETTINGS
    sheet.sheet_view.rightToLeft = True
    sheet.column_dimensions["A"].width = 46
    sheet.column_dimensions["B"].width = 18
    sheet.column_dimensions["C"].width = 70

    rows = [
        ("الإعداد", "القيمة", "ملاحظة"),
        ("تاريخ بدء المشروع", START_DATE, "من الخطة المعتمدة. غيّره ليُعاد حساب مواعيد كل المراحل تلقائياً."),
        ("أيام العطلة الأسبوعية", WEEKEND, "سبع خانات من الاثنين إلى الأحد؛ 1 = عطلة. القيمة الحالية: الجمعة والسبت."),
        ("آخر تحديث للشيت", date.today(), "يُولَّد من قائمة المهام في GitHub."),
    ]
    for row_index, values in enumerate(rows, start=1):
        for column_index, value in enumerate(values, start=1):
            cell = sheet.cell(row=row_index, column=column_index, value=value)
            cell.border = BORDER
            cell.font = HEADER_FONT if row_index == 1 else BODY_FONT
            if row_index == 1:
                cell.fill = HEADER_FILL
    sheet["B2"].number_format = DATE_FORMAT
    sheet["B2"].font = INPUT_FONT
    sheet["B3"].number_format = "@"
    sheet["B3"].font = INPUT_FONT
    sheet["B4"].number_format = DATE_FORMAT

    holidays_header = sheet.cell(row=6, column=1, value="العطل الرسمية (تاريخ في كل خلية)")
    holidays_header.font, holidays_header.fill = HEADER_FONT, HEADER_FILL
    for row in HOLIDAY_ROWS:
        cell = sheet.cell(row=row, column=1)
        cell.number_format, cell.font, cell.border = DATE_FORMAT, INPUT_FONT, BORDER

    note = sheet.cell(row=6, column=3, value=(
        "الخلايا الزرقاء قابلة للتعديل. اكتب كل عطلة رسمية بتاريخ في خلية مستقلة بصيغة 01-01-2027، "
        "فتُستثنى من أيام العمل وتتأخر المواعيد تلقائياً. الحالة في شيت «المهام» تُحدَّث يدوياً، "
        "والمتابعة الحية على لوحة المشروع في GitHub."
    ))
    note.font = BODY_FONT
    note.alignment = Alignment(wrap_text=True, vertical="top")

    workbook.defined_names["StartDate"] = DefinedName("StartDate", attr_text=f"'{SETTINGS}'!$B$2")
    workbook.defined_names["Weekend"] = DefinedName("Weekend", attr_text=f"'{SETTINGS}'!$B$3")
    workbook.defined_names["Holidays"] = DefinedName(
        "Holidays", attr_text=f"'{SETTINGS}'!$A${HOLIDAY_ROWS.start}:$A${HOLIDAY_ROWS.stop - 1}"
    )


def build_tasks(workbook, backlog):
    sheet = workbook.create_sheet(TASKS)
    headers = ["رقم المهمة", "العنوان", "المرحلة", "التقدير (أيام)", "الأولوية", "الحالة", "النوع", "المجال", "تعتمد على", "المفتاح"]
    style_header(sheet, headers, [12, 62, 10, 13, 11, 14, 13, 22, 16, 10])
    numbers = {issue["key"]: issue["number"] for issue in backlog["issues"]}

    for row, issue in enumerate(backlog["issues"], start=2):
        number_cell = sheet.cell(row=row, column=1, value=f"#{issue['number']}")
        number_cell.hyperlink = issue["url"]
        number_cell.font = LINK_FONT
        sheet.cell(row=row, column=2, value=issue["title"])
        sheet.cell(row=row, column=3, value=issue["milestone"])
        sheet.cell(row=row, column=4, value=issue["estimate_days"])
        sheet.cell(row=row, column=5, value="، ".join(labels_of(issue, "priority:", PRIORITY_NAMES)))
        status = sheet.cell(row=row, column=6, value=STATUSES[0])
        status.font = INPUT_FONT
        sheet.cell(row=row, column=7, value="، ".join(labels_of(issue, "type:", TYPE_NAMES)))
        sheet.cell(row=row, column=8, value="، ".join(labels_of(issue, "area:", AREA_NAMES)))
        sheet.cell(row=row, column=9, value=" ".join(f"#{numbers[key]}" for key in issue.get("depends_on", [])))
        sheet.cell(row=row, column=10, value=issue["key"])

    last_row = len(backlog["issues"]) + 1
    style_body(sheet, 2, last_row, len(headers), centered=(1, 3, 4, 5, 6, 9, 10), keep_font=(1, 6))

    validation = DataValidation(type="list", formula1='"' + ",".join(STATUSES) + '"', allow_blank=False)
    validation.error, validation.errorTitle = "اختر حالة من القائمة.", "حالة غير صحيحة"
    sheet.add_data_validation(validation)
    validation.add(f"F2:F{last_row}")

    status_range = f"F2:F{last_row}"
    sheet.conditional_formatting.add(status_range, CellIsRule(operator="equal", formula=['"منجزة"'], fill=PatternFill("solid", fgColor="C6EFCE")))
    sheet.conditional_formatting.add(status_range, CellIsRule(operator="equal", formula=['"قيد التنفيذ"'], fill=PatternFill("solid", fgColor="FFEB9C")))
    sheet.auto_filter.ref = f"A1:J{last_row}"
    return last_row


def build_milestones(workbook, backlog, tasks_last_row):
    sheet = workbook.create_sheet(MILESTONES, index=0)
    headers = ["المرحلة", "الاسم", "الهدف", "المدة (أيام عمل)", "البداية", "النهاية", "عدد المهام", "المنجز", "نسبة الإنجاز", "الحالة", "على GitHub"]
    style_header(sheet, headers, [9, 28, 58, 12, 13, 13, 10, 9, 13, 13, 14])

    tasks = f"'{TASKS}'"
    key_range = f"{tasks}!$C$2:$C${tasks_last_row}"
    days_range = f"{tasks}!$D$2:$D${tasks_last_row}"
    status_range = f"{tasks}!$F$2:$F${tasks_last_row}"

    for index, milestone in enumerate(backlog["milestones"]):
        row = index + 2
        name = milestone["title"].split(" ", 1)[1]
        sheet.cell(row=row, column=1, value=milestone["key"])
        sheet.cell(row=row, column=2, value=name)
        sheet.cell(row=row, column=3, value=milestone["goal"])
        sheet.cell(row=row, column=4, value=f"=SUMIFS({days_range},{key_range},A{row})")
        start = "=WORKDAY.INTL(StartDate-1,1,Weekend,Holidays)" if index == 0 else f"=WORKDAY.INTL(F{row - 1},1,Weekend,Holidays)"
        sheet.cell(row=row, column=5, value=start)
        sheet.cell(row=row, column=6, value=f"=WORKDAY.INTL(E{row},MAX(ROUNDUP(D{row},0),1)-1,Weekend,Holidays)")
        sheet.cell(row=row, column=7, value=f"=COUNTIFS({key_range},A{row})")
        sheet.cell(row=row, column=8, value=f'=COUNTIFS({key_range},A{row},{status_range},"منجزة")')
        sheet.cell(row=row, column=9, value=f'=IF(D{row}=0,0,SUMIFS({days_range},{key_range},A{row},{status_range},"منجزة")/D{row})')
        sheet.cell(row=row, column=10, value=(
            f'=IF(I{row}>=1,"منجزة",IF(TODAY()>F{row},"متأخرة",'
            f'IF(OR(I{row}>0,TODAY()>=E{row}),"قيد التنفيذ","لم تبدأ")))'
        ))
        link = sheet.cell(row=row, column=11, value="فتح المرحلة")
        link.hyperlink = f"{REPO_URL}/milestone/{index + 1}"
        link.font = LINK_FONT
        sheet.cell(row=row, column=5).number_format = DATE_FORMAT
        sheet.cell(row=row, column=6).number_format = DATE_FORMAT
        sheet.cell(row=row, column=9).number_format = "0%"

    last_row = len(backlog["milestones"]) + 1
    total_row = last_row + 1
    style_body(sheet, 2, last_row, len(headers), centered=(1, 4, 5, 6, 7, 8, 9, 10, 11), keep_font=(11,))

    totals = {
        1: "المجموع",
        4: f"=SUM(D2:D{last_row})",
        5: "=E2",
        6: f"=F{last_row}",
        7: f"=SUM(G2:G{last_row})",
        8: f"=SUM(H2:H{last_row})",
        9: f"=IF(D{total_row}=0,0,SUMPRODUCT(D2:D{last_row},I2:I{last_row})/D{total_row})",
    }
    for column in range(1, len(headers) + 1):
        cell = sheet.cell(row=total_row, column=column, value=totals.get(column))
        cell.font, cell.fill, cell.border = TOTAL_FONT, TOTAL_FILL, BORDER
        cell.alignment = Alignment(horizontal="center", vertical="center")
    sheet.cell(row=total_row, column=5).number_format = DATE_FORMAT
    sheet.cell(row=total_row, column=6).number_format = DATE_FORMAT
    sheet.cell(row=total_row, column=9).number_format = "0%"

    sheet.conditional_formatting.add(f"I2:I{last_row}", DataBarRule(start_type="num", start_value=0, end_type="num", end_value=1, color="5B9BD5"))
    status_cells = f"J2:J{last_row}"
    for text, color in (("منجزة", "C6EFCE"), ("قيد التنفيذ", "FFEB9C"), ("متأخرة", "FFC7CE")):
        sheet.conditional_formatting.add(status_cells, FormulaRule(formula=[f'J2="{text}"'], fill=PatternFill("solid", fgColor=color)))


def main(backlog_path, output_path):
    with open(backlog_path, encoding="utf-8") as handle:
        backlog = json.load(handle)
    missing = [issue["key"] for issue in backlog["issues"] if "number" not in issue]
    if missing:
        raise SystemExit(f"issues without GitHub numbers: {missing}")

    workbook = Workbook()
    build_settings(workbook)
    tasks_last_row = build_tasks(workbook, backlog)
    build_milestones(workbook, backlog, tasks_last_row)
    workbook.active = 0
    workbook.calculation.fullCalcOnLoad = True
    workbook.save(output_path)
    print(f"written {output_path}: {len(backlog['milestones'])} milestones, {len(backlog['issues'])} tasks")


if __name__ == "__main__":
    main(sys.argv[1], sys.argv[2])
