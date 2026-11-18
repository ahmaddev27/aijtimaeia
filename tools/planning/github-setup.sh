#!/usr/bin/env bash
# One-time GitHub setup: labels and milestones for ahmaddev27/aijtimaeia. Idempotent; retries flaky network calls.
set -u
REPO=ahmaddev27/aijtimaeia

retry() {
  local attempt=1
  until "$@" >/dev/null 2>&1; do
    if [ "$attempt" -ge 6 ]; then echo "FAILED: $*" >&2; return 1; fi
    attempt=$((attempt + 1))
  done
}

label() { retry gh label create "$1" --repo "$REPO" --color "$2" --description "$3" --force; }

echo "== removing default labels"
for name in "bug" "documentation" "duplicate" "enhancement" "good first issue" "help wanted" "invalid" "question" "wontfix"; do
  gh label delete "$name" --repo "$REPO" --yes >/dev/null 2>&1 || true
done

echo "== type labels"
label "type:feature"     1D76DB "ميزة وظيفية جديدة"
label "type:infra"       5319E7 "تأسيس وبنية تحتية"
label "type:docs"        0075CA "توثيق وتخطيط"
label "type:security"    B60205 "أمان وحماية البيانات"
label "type:performance" FBCA04 "أداء وسرعة"
label "type:test"        0E8A16 "اختبارات"
label "type:bug"         D73A4A "خلل"

echo "== area labels"
label "area:auth"        C5DEF5 "الدخول والجلسات والتحقق الثنائي"
label "area:permissions" C5DEF5 "المستخدمون والأدوار والصلاحيات"
label "area:audit"       C5DEF5 "سجل التدقيق"
label "area:import"      C5DEF5 "الاستيراد والدمج ومراجعة البيانات"
label "area:search"      C5DEF5 "الاستعلام والبحث والفلاتر"
label "area:persons"     C5DEF5 "بيانات الشخص وصفحة التفاصيل"
label "area:case-study"  C5DEF5 "دراسة الحالة وكتابها"
label "area:approval"    C5DEF5 "الاعتماد والصرف"
label "area:reports"     C5DEF5 "التقارير واللوحة الرئيسية"
label "area:export"      C5DEF5 "التصدير Excel وPDF"
label "area:admin"       C5DEF5 "الإعدادات والجداول المرجعية"
label "area:ui"          C5DEF5 "الواجهة والمكونات العامة وRTL"
label "area:pwa"         C5DEF5 "PWA والموبايل"
label "area:database"    C5DEF5 "قاعدة البيانات والفهارس"
label "area:cache-queue" C5DEF5 "الكاش والطوابير"
label "area:devops"      C5DEF5 "CI وDocker والنشر"

echo "== priority labels"
label "priority:critical" B60205 "حرج: يمنع ما بعده"
label "priority:high"     D93F0B "عالي"
label "priority:medium"   FBCA04 "متوسط"
label "priority:low"      0E8A16 "منخفض"

echo "== milestones"
existing=""
for attempt in 1 2 3 4 5 6; do
  existing=$(gh api "repos/$REPO/milestones?state=all&per_page=100" --jq '.[].title' 2>/dev/null) && break
done

milestone() {
  if printf '%s\n' "$existing" | grep -qxF "$1"; then echo "exists: $1"; return 0; fi
  retry gh api -X POST "repos/$REPO/milestones" -f title="$1" -f due_on="$2T12:00:00Z" -f description="$3" && echo "created: $1"
}

milestone "M0 التوثيق والتخطيط"        2026-11-19 "وثيقة المتطلبات ونموذج البيانات وخطة التطوير وإعداد GitHub."
milestone "M1 تأسيس المشروع"           2026-11-26 "مشروع Laravel وReact بالعربية وRTL، والدخول الآمن، والـ CI وصورة Docker."
milestone "M2 المستخدمين والصلاحيات"   2026-12-01 "الصلاحيات الدقيقة والأدوار وإدارة المستخدمين وسجل التدقيق."
milestone "M3 الاستيراد والدمج"        2026-12-09 "دمج ملفات الإكسيل الثلاثة في سجل أشخاص واحد بدون تعارض، مع مراجعة البيانات والفهارس."
milestone "M4 الاستعلام والتفاصيل"     2026-12-16 "بحث وفلاتر سريعة بشكل الإكسيل، وصفحة تفاصيل الشخص وتعديله، والتصدير."
milestone "M5 دراسة الحالة"            2026-12-23 "إنشاء دراسة الحالة برقم صادر فريد وطباعة كتابها PDF."
milestone "M6 الاعتماد والصرف"         2026-12-27 "البحث برقم الصادر وتسجيل الصرف أو الرفض أو التراجع."
milestone "M7 التقارير والتصدير"       2026-12-31 "محرك تصدير موحد وتقارير PDF واللوحة الرئيسية."
milestone "M8 PWA والموبايل"           2027-01-04 "التثبيت على الموبايل ومراجعة كل الشاشات."
milestone "M9 الأداء والأمان والنشر"   2027-01-11 "اختبار الحمل والمراجعة الأمنية والنشر بـ Docker والنسخ الاحتياطي ونقل البيانات."

echo "== verify"
for attempt in 1 2 3 4 5 6; do
  labels=$(gh label list --repo "$REPO" --limit 100 --json name --jq 'length' 2>/dev/null) && break
done
for attempt in 1 2 3 4 5 6; do
  milestones=$(gh api "repos/$REPO/milestones?state=all&per_page=100" --jq 'map("\(.number)|\(.title)|\(.due_on[0:10])") | .[]' 2>/dev/null) && break
done
for attempt in 1 2 3 4 5 6; do
  description=$(gh repo view "$REPO" --json description --jq '.description' 2>/dev/null) && break
done
echo "labels: $labels (expected 27)"
echo "repo description: $description"
printf '%s\n' "$milestones"
