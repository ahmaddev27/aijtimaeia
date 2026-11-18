# أدوات التخطيط (المرحلة M0)

أدوات تولّد ملفات التخطيط من `docs/backlog.json` و`docs/SRS.md`، وتزامن المهام مع GitHub.
لا تقرأ أي بيانات شخصية، ولا علاقة لها بالتطبيق نفسه.

## المتطلبات
- Python 3.11 أو أحدث، مع `openpyxl` و`python-docx`.
- `gh` مسجّل الدخول، وله صلاحية `project`. هاد للمزامنة مع GitHub بس.
- على ويندوز: شغّل الأوامر مع `PYTHONIOENCODING=utf-8`.

## الأوامر (من جذر المستودع)

| الأمر | الوظيفة |
|---|---|
| `python tools/planning/validate_backlog.py docs/backlog.json --srs docs/SRS.md` | فحص الـ backlog: الحقول، التقديرات، الاعتماديات، أقسام الوصف، وتغطية كل متطلبات الـ SRS |
| `python tools/planning/apply_backlog_patch.py docs/backlog.json <patch.json>` | تطبيق تعديلات على مهام محددة. الحقول المسموحة: title، labels، estimate_days، depends_on، srs_refs، body |
| `python tools/planning/github_backlog.py docs/backlog.json [--dry-run]` | مزامنة الـ issues واللوحة والتقديرات مع GitHub. آمن لإعادة التشغيل، والمطابقة بمفتاح المهمة |
| `python tools/planning/srs_traceability.py docs/SRS.md docs/backlog.json` | تعبئة جدول ربط المتطلبات بالمهام داخل الـ SRS |
| `python tools/planning/build_milestones_xlsx.py docs/backlog.json docs/milestones.xlsx` | توليد شيت المراحل، والتواريخ فيه معادلات `WORKDAY.INTL` |
| `python tools/planning/md_to_docx.py docs/SRS.md docs/SRS.docx` | توليد نسخة Word عربية RTL من الـ SRS |
| `powershell -File tools/planning/excel_recalc.ps1 -Path docs/milestones.xlsx` | إعادة حساب الشيت بـ Excel والإبلاغ عن أخطاء المعادلات. بس على جهاز فيه Excel |
| `bash tools/planning/github-setup.sh` | إنشاء الـ labels والـ milestones على GitHub. لمرة واحدة |

## الترتيب بعد أي تعديل على الـ backlog أو الـ SRS
1. `validate_backlog.py` لازم يطلع 0 errors.
2. `github_backlog.py`، ثم `--dry-run` لازم يطلع بدون أي تغيير.
3. `srs_traceability.py`، ثم `build_milestones_xlsx.py` و`md_to_docx.py`.
4. `php scripts/check-sensitive-data.php` على كل ملف تغيّر.
