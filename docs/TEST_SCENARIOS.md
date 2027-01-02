# مصفوفة سيناريوهات الاختبار

تحدد هذه الوثيقة الأدوار والفلوهات وما يجب اختباره في كل منها، حالات إيجابية وسلبية، مع ربط كل صف بالاختبار الذي يغطيه.

- **Pest (Feature)**: اختبارات HTTP على المسارات. اختبارا الفلو الكاملان في `tests/Feature/Flows/`.
- **Playwright**: اختبارات المتصفح في `tests/e2e/specs/`، تعمل في `.github/workflows/e2e.yml` على بيانات وهمية يبذرها `E2eSeeder` في قاعدة اسمها ينتهي بـ `_testing`.
- **يدوي (UAT)**: يفحصه المستخدم بنفسه عند الاستلام.
- **قيد التنفيذ**: ميزة لم تُدمج بعد؛ تُضاف اختباراتها مع PR الميزة نفسها.

## القاعدة

كل PR لميزة جديدة يضيف اختبار فلو Pest واحداً يمشي القصة كاملة عبر المسارات، ومواصفات Playwright تحت `tests/e2e`، وصفوفاً في هذه المصفوفة. ويعمل على بيانات وهمية مبذورة فقط.

## الحسابات الوهمية (E2eSeeder)

| الحساب | الدور | ملاحظة |
|---|---|---|
| `e2e.super` | السوبر أدمن | يمر من `Gate::before` |
| `e2e.manager` | مدير النظام | كل الصلاحيات |
| `e2e.researcher` | باحث اجتماعي | ينشئ دراسات الحالة |
| `e2e.approver` | معتمد صرف | بلا صلاحية التراجع |
| `e2e.reports` | مشاهد تقارير | بلا صلاحية الهيكل |
| `e2e.viewer` | مستعلم فقط | `persons.view` وحدها |
| `e2e.staff` | حساب محافظة (الدور الجاهز، #254) | محافظة أ، بوابة المحافظة وحدها، وله 3 طلبات أعضاء (ومحافظة ب طلب واحد) |
| `e2e.gov_a` / `e2e.gov_b` | موظف محافظة | مقيّد بمحافظته، بلا `external_cases.all_governorates`، مع الكشف والتصدير والطباعة |

## 1. الدخول والجلسة

| السيناريو | النوع | الدور | التغطية |
|---|---|---|---|
| دخول صحيح باسم المستخدم وكلمة المرور | إيجابي | كل الأدوار | Playwright: `auth.spec.ts` + Pest: `tests/Feature/Auth` |
| كلمة مرور خاطئة تظهر رسالة عربية | سلبي | أي مستخدم | Playwright: `auth.spec.ts` |
| اسم مستخدم غير موجود برسالة مطابقة | سلبي | غير موجود | Playwright: `auth.spec.ts` |
| تسجيل الخروج ينهي الجلسة | إيجابي | أي مستخدم | Playwright: `auth.spec.ts` |
| زائر غير مسجل يُحوَّل إلى صفحة الدخول | سلبي | زائر | Playwright: `auth.spec.ts` |
| قفل الحساب بعد 5 محاولات فاشلة | سلبي | أي مستخدم | Pest: `tests/Feature/Auth` |
| بعد الدخول الصحيح يصل المستخدم إلى اللوحة مباشرة بلا خطوة ثانية، ومسارات التحقق الثنائي القديمة (تحدي الدخول و`user/two-factor-*` وإعادة التعيين والإعفاء من الإدارة) تردّ 404، وعنوان صفحة الأمان القديمة `settings/security` يحوّل إلى الملف الشخصي (#380) | إيجابي/سلبي | أي مستخدم | Pest: `tests/Feature/Auth` و`tests/Feature/Settings/SecurityTest.php` |
| كلمة المرور المؤقتة تعمل 72 ساعة ثم يُرفض الدخول برسالة عربية تطلب إعادة التعيين من المدير مع قيد تدقيق بمعرّف داخلي، وكلمة خاطئة تأخذ الرسالة العامة، وإعادة التعيين تبدأ مدة جديدة وتغيير المستخدم لها يُنهيها (#269) | سلبي | مستخدم بكلمة مؤقتة | Pest: `Auth/LoginTest.php` + `Flows/GovernorateStaffFlowTest.php` |
| قفل اسم المستخدم 15 دقيقة بعد 30 فشل خلال ساعة من عناوين مختلفة، بلا حساسية لحالة الأحرف، ولا يمس غيره، وقيد القفل بلا النص المكتوب (#268) | سلبي | أي مستخدم | Pest: `tests/Feature/Auth/UsernameThrottleTest.php` |
| الجلسة مشفرة افتراضياً ومحتواها المخزن غير مقروء، ولا تعود هوية أو اسم أو جوال كمدخلات قديمة بعد فشل تحقق (#268) | إيجابي | كل الأدوار | Pest: `tests/Feature/Auth/SessionEncryptionTest.php` |

## 2. الهيكل (الأشخاص)

| السيناريو | النوع | الدور | التغطية |
|---|---|---|---|
| بحث برقم الهوية | إيجابي | باحث | Playwright: `persons.spec.ts` |
| بحث بالاسم بأي ترتيب مع توحيد الهمزة | إيجابي | باحث | Playwright: `persons.spec.ts` + Pest: `tests/Feature/Persons` |
| بحث بالجوال | إيجابي | باحث | Playwright: `persons.spec.ts` |
| بحث بلا نتائج يعرض حالة فارغة | سلبي | باحث | Playwright: `persons.spec.ts` |
| كتابة الهوية رقماً رقماً بتوقفات أطول من مهلة التأخير تنتهي بصف الشخص بلا رسالة قديمة؛ والنص غير المكتمل يعيد 200 مع `searchError` بلا نتائج ولا flash، والتصدير يرفضه (#357) | إيجابي/سلبي | باحث | Playwright: `persons.spec.ts` + Pest: `Persons/PersonSearchTest.php` + Vitest: `pages/persons/index.test.tsx` |
| بحث بكتابة أخرى لاسم الشخص وردت في ملف مستورد (بأي ترتيب وبطي الهمزة والتاء المربوطة): يظهر الشخص مع سطر «ورد أيضاً باسم»، واسم غير مرتبط لا يجده، والاستيراد يعبّئ الكتابات، وتعديل الاسم يحدّثها، والأمر `persons:fill-other-names` (تجريبي لا يكتب، وحقيقي مرتين بلا تغيير) يعبّئ الموجود، وقائمة دراسات الحالة وبحث الصرف يأخذان القاعدة (#385) | إيجابي/سلبي | باحث | Pest: `Persons/OtherNamesSearchTest.php` + `Import/ImportOtherNamesTest.php` + `Explain/PersonSearchExplainTest.php` + Vitest: `other-names-line.test.tsx` + Playwright: `persons.spec.ts` |
| بحث ذكي بأي جزء من الاسم: الاسم الأول مع الجزء الثاني من اسم عائلة «ابو» يجد الشخص، و«ابو» صريحة تبقى دقيقة، و«الرحيم» يجد «عبد الرحيم»، وجزء من حرفين بعد «ابو» عبر LIKE، ورموز الـ boolean لا تُحقن، وبحث طلبات الانتساب وقائمة الحالات الخارجية بالقاعدة نفسها | إيجابي/سلبي | باحث | Pest: `Persons/SmartNameSearchTest.php` + `Unit/Services/Search/NameSearchTermsTest.php` + Playwright: `persons.spec.ts` |
| بداية الهوية من 3 أرقام حتى 12 تظهر الشخص رقماً رقماً (والهوية المخزّنة بـ 8 أو 10 أرقام)، و9 أرقام تطابق تام، و05 مع 3 إلى 8 جوال، ورقم أو رقمان تلميح هادئ بلا بحث، وأكثر من 12 رفض، والبداية القصيرة مقطوعة عند الحد، ولا تبقى نتيجة سابقة تحت نص أحدث (#385) | إيجابي/سلبي | باحث | Pest: `Persons/IdPrefixSearchTest.php` + `Unit/Services/Search/SearchQueryClassifierTest.php` + `Explain/PersonSearchExplainTest.php` + Vitest: `use-person-search.test.tsx` + Playwright: `persons.spec.ts` |
| فلتر المحافظة | إيجابي | باحث | Playwright: `persons.spec.ts` |
| فتح صفحة التفاصيل | إيجابي | باحث | Playwright: `persons.spec.ts` |
| تعديل شخص بصلاحية التعديل | إيجابي | باحث | Playwright: `persons.spec.ts` |
| المستعلم لا يرى زر التعديل، والرابط المباشر 403 | سلبي | مستعلم فقط | Playwright: `persons.spec.ts` |
| مشاهد التقارير لا يدخل الهيكل (403) | سلبي | مشاهد تقارير | Playwright: `persons.spec.ts` |
| إضافة شخص وحذفه واستعادته | إيجابي/سلبي | مدير النظام | Pest: `tests/Feature/Persons` |
| تعبئة مهمة المجالس: التجريبي يعدّ ولا يكتب، و`--apply` ينشئ المهمة إن غابت ويعطيها للأحياء بلا مهمة مع قيد تدقيق لكل فرد، ومن له مهمة والمحذوف لا يتغيّران، وإعادة التشغيل بلا أثر، ويُرفض أثناء استيراد أو دمج | إيجابي/سلبي | المشرف التقني | Pest: `Councils/CouncilTaskTest.php` |
| عضو مجلس له مهمة أخرى تظهر المهمتان في القائمة وبطاقة الجوال وصفحة الفرد والتصدير بلا تكرار، وفلتر «عضو مجلس تنظيمي» يشمله | إيجابي | مدير النظام | Pest: `Councils/CouncilTaskTest.php` + `Explain/CouncilTaskExplainTest.php`، Vitest: `person-results.test.tsx` |

## 3. دراسات الحالة

| السيناريو | النوع | الدور | التغطية |
|---|---|---|---|
| إنشاء دراسة لشخص موجود ثم تنزيل الكتاب PDF (ولا يُحفظ شيء) | إيجابي | باحث | Playwright: `case-studies.spec.ts` + Pest: `Flows/CaseStudyFlowTest.php` |
| مرة واحدة في الشهر: إدخال ثانٍ للاسم في الشهر نفسه مرفوض، وكذلك «صرف جديد» و«استبدال الاسم»، والشهر الآخر مقبول، والمرفوضة والمحذوفة لا تُحسبان | إيجابي/سلبي | باحث | Pest: `CaseStudyCreateTest.php` و`RepeatDisbursementTest.php` و`ReplacePersonTest.php` |
| الدراسة تظهر «قيد الانتظار» في القائمة | إيجابي | باحث | Playwright: `case-studies.spec.ts` |
| تنبيه التكرار لشخص عنده دراسة قيد الانتظار | إيجابي | باحث | Playwright: `case-studies.spec.ts` |
| الأسماء القريبة: كتابة اسم بلا هوية تعرض القريب منه في الهيكل (فرق حرف أو همزة، «عبد الله»/«عبدالله»)، واختياره يعبئ الفورم كالبحث بالهوية، و«ليس هو، اسم جديد» يعيد ما كُتب، و«اختيار» لا يعمل على نتائج نص سابق، وتغيير الاسم أثناء الجلب يلغي الاختيار، و«استخدم ما كتبته» لا يبدّل الاسم (زر مستقل يعرض المحفوظ والمكتوب)، ولا تمرير جانبي على 360 بكسل | إيجابي | باحث | Playwright: `case-studies.spec.ts` + Vitest: `create.test.tsx` و`close-names-panel.test.tsx` و`close-names.test.ts` |
| الأسماء القريبة: اختيار اسم ثم تصحيحه وحفظه في الهيكل مع الدراسة دون إضافة اسم جديد، وتغيير المحافظة يفرّغ القاطع والمنطقة القديمين بينما الحقل الفارغ العادي لا يمسح محفوظاً | إيجابي | من يملك `persons.update` | Pest: `Flows/CaseStudyCloseNameFlowTest.php` |
| الأسماء القريبة: 403 بلا `case_studies.create`، 422 بلا اسم أو أطول من 190، 429 بعد 90 طلباً في الدقيقة، لا نتائج لكلمة واحدة ولا للمحذوفين، والاستعلام على فهرس البحث النصي، وعند قصّ المرشحين يبقى الاسم المطابق ثم ما يبدأ به | سلبي | باحث | Pest: `CaseStudies/CaseStudyCloseNamesTest.php` و`CaseStudyCreateRoutePermissionsTest.php` و`Unit/CaseStudies/CloseNameRankingRulesTest.php` و`Explain/CaseStudyCloseNamesExplainTest.php` |
| هوية غير موجودة تعرض رسالة الإدخال اليدوي | سلبي | باحث | Playwright: `case-studies.spec.ts` |
| فورم معبّأ: المرور على رابط في القائمة الجانبية لا يسأل، والضغط يسأل، و«مغادرة دون حفظ» تفتح الصفحة | إيجابي | باحث | Playwright: `case-studies.spec.ts` + Vitest: `use-unsaved-changes.test.tsx` |
| بحث قائمة دراسات الحالة بالاسم (أي ترتيب، وتوحيد الهمزات والتاء المربوطة) أو برقم الهوية (ولو بأرقام عربية-هندية)، مع الحالة والمحافظة والترقيم والترتيب، ويشمل شخصاً حُذف لاحقاً، والتصدير يحترمه دون حفظ النص في التدقيق، ونص لا يُبحث به يردّ 200 برسالة تحت المربع ويرفضه التصدير (#371) | إيجابي + سلبي | باحث | Pest: `CaseStudies/ListSearchTest.php` + `Explain/CaseStudyListExplainTest.php` + Vitest: `search-box.test.tsx` + Playwright: `case-studies.spec.ts` |
| الجهة المرسلة لا تُطبع في الكتاب وتبقى في صفحة الدراسة | إيجابي | باحث | Pest: `CaseStudies/CaseStudySenderTest.php` |
| صفحة الإنشاء والقائمة 403 بلا الصلاحية | سلبي | مستعلم فقط | Playwright: `case-studies.spec.ts` + Pest: `tests/Feature/CaseStudies` |
| سجل التدقيق يحمل كل خطوة (إنشاء، طباعة، صرف) | إيجابي | باحث + معتمد | Pest: `Flows/CaseStudyFlowTest.php` |
| الجهة المرسلة: اختيار لجنة أو «أخرى» باسم إجباري ثم الظهور في الصفحة والقائمة (فلتر بالجهة) | إيجابي | باحث | Playwright: `case-studies.spec.ts` + Pest: `Flows/CaseStudyFlowTest.php` و`tests/Feature/CaseStudies/CaseStudySenderTest.php` |
| لجنة غير موجودة أو معطلة، أو «أخرى» بلا اسم: خطأ تحقق بالعربي | سلبي | باحث | Playwright: `case-studies.spec.ts` + Pest: `CaseStudySenderTest.php` |
| كشف شهري (#350): زر ونافذة، الشهر والسنة والحالة والمحافظة والجهة، سطر يقول أي تاريخ يحسب الشهر، وتنزيل ملف Excel باثني عشر عموداً فقط (فيها المبلغ والعملة واليوم والتاريخ من تاريخ الصرف أو الرفض أو الكتاب حسب الحالة) | إيجابي | مدير النظام | Playwright: `contact-sheet.spec.ts` + Pest: `Flows/ContactSheetFlowTest.php` + Vitest: `monthly-sheet-dialog.test.tsx` و`monthly-sheet-query.test.ts` |
| الأعمدة التنظيمية (المحافظة، القاطع، المنطقة، المهمة) بهذا الترتيب في الكشف الشهري وقائمة الدراسات وقيد الانتظار وقائمة الحالات الإنسانية وكشف الدفعة وتصدير الأشخاص (ولو أُخفيت من الشاشة)؛ مهمة الدراسة قبل مهمة الشخص، وخلية فارغة لشخص بلا قاطع ومنطقة ومهمة (#358) | إيجابي | مدير النظام | Pest: `ContactSheetExportTest.php` و`CaseStudies/ExportTest.php` و`PendingExportTest.php` و`ExternalCaseListExportTest.php` و`ExternalCaseBatchExcelTest.php` و`Export/PersonExportTest.php` و`PersonColumnsTest.php` + Playwright: `contact-sheet.spec.ts` + Vitest: `monthly-sheet-dialog.test.tsx` |
| الكشف الشهري: الأعمدة بترتيبها دون مبلغ، الهوية والجوال نص بالصفر الأول، بدائل الهوية والجوال، شخص محذوف، سطر لكل دراسة | إيجابي | مستخدم بصلاحيتي العرض والتصدير | Pest: `CaseStudies/ContactSheetExportTest.php` |
| الكشف الشهري: أول وآخر يوم من الشهر بتوقيت العمل لتاريخ الكتاب والصرف والرفض، والفلاتر (الحالة والمحافظة والجهة) | إيجابي | مستخدم بصلاحيتي العرض والتصدير | Pest: `ContactSheetExportTest.php` |
| الكشف الشهري: 403 بلا صلاحية العرض أو التصدير، 422 لشهر ناقص أو خاطئ أو قبل 2000 أو مستقبلي، 429 لتنزيلين معاً | سلبي | مستخدم ناقص الصلاحية | Pest: `ContactSheetExportTest.php` + Playwright: `contact-sheet.spec.ts` |
| الكشف الشهري: سجل التدقيق بمفاتيح الفلاتر وعدد الصفوف دون اسم أو هوية أو جوال، وعدد استعلامات ثابت للدفعة | إيجابي | مستخدم بصلاحيتي العرض والتصدير | Pest: `ContactSheetExportTest.php` و`tests/Feature/Explain/CaseStudyContactSheetExplainTest.php` |
| استيراد دراسات من Excel: تحميل النموذج، فحص الملف، ثم الاستيراد بنتيجة (العدد ونطاق الصادر ورابط الدفعة) (#253) | إيجابي | سوبر أدمن | Playwright: `case-study-import.spec.ts` + Pest: `Flows/CaseStudyImportFlowTest.php` و`tests/Feature/CaseStudyImport/CaseStudyImportTest.php` و`CaseStudyImportTemplateTest.php` |
| نموذج الاستيراد: عمود «جهة الصرف» في «القيم المسموحة» يسرد المحافظات ثم البنود الفعّالة، وعمود المحافظات للمحافظة وحدها (طلب المالك 2026-12-22) | إيجابي | من يملك صلاحية الاستيراد | Pest: `tests/Feature/CaseStudyImport/CaseStudyImportTemplateTest.php` |
| الاستيراد: المحافظة و«جهة الصرف» مكتوبة «محافظة X» أو باسم من كلمتين بمسافة أو بدونها تُقرأ المحافظة نفسها، واسم غير موجود يبقى خطأ (طلب المالك 2026-12-22) | إيجابي وسلبي | — | Pest: `tests/Unit/Import/CaseImportGovernorateLookupTest.php` |
| الاستيراد: «الجهة المرسلة» اسم محافظة («محافظة X» أو بمسافات مختلفة) تُحفظ جهة أخرى باسم المحافظة في النظام، واللجنة الفعّالة بنفس الاسم تُقدَّم، والاسم غير المعروف يبقى كما كُتب (طلب المالك 2026-12-22) | إيجابي وسلبي | — | Pest: `tests/Unit/Import/CaseImportSenderLookupTest.php` |
| الاستيراد: «الجهة المرسلة» اسم محافظة تظهر في المعاينة «محافظة» (لا «جهة أخرى») وتُحفظ جهة أخرى، والملخص يعدّ صفوف المحافظات وحدها (طلب المالك 2026-12-22) | إيجابي | — | Pest: `CaseStudyImportTest.php` و`Unit/Import/CaseImportSenderLookupTest.php` + Vitest: `import-senders.test.tsx` |
| الاستيراد: هوية لا تجتاز التحقق لشخص جديد خطأ على «رقم الهوية» يمنع الحفظ ولا يُكتب شيء، ولشخص موجود في السجل بالرقم نفسه تنبيه فقط (طلب المالك 2026-12-22) | سلبي | — | Pest: `CaseStudyImportTest.php` |
| الاستيراد: أخطاء الصفوف بالعربي، تكرار الهوية، بصمة مختلفة، حد 500 صف، بلا كتابة جزئية | سلبي | سوبر أدمن | Pest: `CaseStudyImportTest.php` و`CaseImportReaderTest.php` + Vitest: `case-study-import.test.ts` |
| الاستيراد: «الهوية صحيحة، أضفها» يضيف شخصاً جديداً برقم لا يجتاز خانة التحقق، والتأكيد للرقم نفسه فقط، ورقم ناقص لا يُؤكَّد، ومن أُضيف يدوياً بالرقم نفسه يُعرف ولا يُضاف مرة ثانية (طلب المالك 2026-12-28) | إيجابي/سلبي | سوبر أدمن | Pest: `CaseImportCorrectionsTest.php` و`Explain/CaseStudyImportExplainTest.php` (Q10h2) + Vitest: `import-preview.test.tsx` + Playwright: `import-corrections.spec.ts` |
| الاستيراد: لا يتكرر الاسم في الشهر نفسه (طلب المالك 2026-12-28): من الملف نفسه أو من ملف آخر خطأ على كل صف، والشهر من تاريخ الصرف، والمحذوفة والمرفوضة لا تُحسبان، والملف نفسه يُقبل بعد حذف دراساته أو في شهر آخر، و«استثناء كل الصفوف الخاطئة» يُبقي الباقي | إيجابي/سلبي | سوبر أدمن | Pest: `CaseStudyImportTest.php` و`CaseStudyImportDisbursedTest.php` و`Flows/CaseStudyImportFlowTest.php` و`Explain/CaseStudyImportExplainTest.php` (Q10i2) + Vitest: `import-preview.test.tsx` + Playwright: `case-study-import.spec.ts` |
| الاستيراد: 403 بلا `case_studies.import` (مدير النظام والباحث) وبلا تأكيد كلمة المرور وحد المعدل | سلبي | مدير النظام + باحث | Pest: `Security/RoutePermissionsTest.php` و`RememberConfirmRoutesTest.php` و`MissingRateLimitsTest.php` + `Unit/Enums/PermissionCatalogTest.php` |
| الاستيراد: الجهة المرسلة عمود في الملف (#375): مطابقة اسم لجنة فعّالة بالهمزات والمسافات فتُربط باللجنة، وغيرها «جهة أخرى» بالنص، ولجنة معطّلة نص حر، واسمان فعّالان متطابقان خطأ، وصف بلا جهة أو أطول من 150 أو فيه `<` خطأ بالصف والعمود، ملف بالنموذج القديم يطلب تنزيل الجديد، جهات مختلطة في ملف واحد، عدد استعلامات ثابت، المعاينة تعرض جهة كل صف ونوعها، النموذج يسرد اللجان الفعّالة، وبوابة المحافظة بلا تغيير | إيجابي/سلبي | سوبر أدمن + حساب المحافظة | Pest: `CaseStudyImportTest.php` و`CaseStudyImportTemplateTest.php` و`Unit/Import/CaseImportColumnsTest.php` و`Governorate/GovernorateCaseImportTest.php` + Vitest: `import-senders.test.tsx` و`case-study-import.test.ts` + Playwright: `case-study-import.spec.ts` |
| الاستيراد بنوعين «غير مصروفة» و«تم الصرف» بنموذج من عشرة أعمدة (طلب المالك 2026-12-21): نوع إلزامي وتاريخ صرف إلزامي لا يتجاوز اليوم، الدراسات تُكتب مصروفة بحقول `approve` وتدقيقها ونسخة بيانات واحدة، جهة الصرف بند أو محافظة أو محافظة الدراسة، مبلغ ناقص أو جهة سيئة أو نموذج قديم يرفض الملف كله، النوع أو التاريخ المتغيّر بين المعاينة والحفظ يرفض، 403 لـ«تم الصرف» بلا `disbursements.approve`، الكشف الشهري يشمل المستوردة في الشهر المختار، والكتاب والعرض والتعديل تتحمل وصفاً وسكناً فارغين | إيجابي/سلبي | سوبر أدمن | Pest: `CaseStudyImport/CaseStudyImportDisbursedTest.php` و`Unit/Import/CaseImportColumnsTest.php` + Vitest: `case-study-import.test.ts` + Playwright: `case-study-import.spec.ts` |
| الاستيراد: تحويل الهوية والهاتف والتاريخ والتسميات، وفلتر القائمة بالدفعة بفهرس (Q10g-Q10k) | إيجابي | النظام | Pest: `Unit/Import/CaseImportConverterTest.php` و`CaseImportColumnsTest.php` + `Explain/CaseStudyImportExplainTest.php` |
| سطر «من» في الكتاب فوق الموضوع، ولا يتغير بإعادة تسمية اللجنة، ويُحذف للدراسة القديمة | إيجابي | باحث | Pest: `CaseStudyLetterRendererTest.php` + `CaseStudySenderTest.php` |
| فلتر الجهة بفهرس وعمود «الجهة المرسلة» في التصدير | إيجابي | باحث | Pest: `Explain/CaseStudyListExplainTest.php` + `CaseStudies/ExportTest.php` |
| تعديل الدراسة لـ«قيد الانتظار» و«تم الصرف» فقط، والمرفوضة ترفض حتى للسوبر أدمن، والحذف بقواعده | إيجابي وسلبي | باحث / مدير | Pest: `CaseStudies/EditTest.php` + `CaseStudies/EditDisbursedTest.php` |
| تعديل بيانات دراسة مصروفة بلا مال لمن يملك `case_studies.update` وحده: المبلغ والبند ولحظة الصرف والصارف كما هي، والتدقيق للحقول المتغيرة (طلب المالك 2026-12-26) | إيجابي | باحث | Pest: `CaseStudies/EditDisbursedTest.php` |
| مال الدراسة المصروفة: 403 بلا صلاحيتي الصرف والتراجع ولا يُكتب الوصف أيضاً، وإرسال نصف الحقول 422، والبصمة القديمة 422، وإرسال المال لدراسة ليست مصروفة 422، ونموذج قيد الانتظار المحفوظ بعد الصرف لا يمسّ المال | سلبي | باحث / مدير | Pest: `CaseStudies/EditDisbursedTest.php` |
| تاريخ الصرف: اليوم نفسه يبقي اللحظة، والأقدم مقبول، واليوم قبل الظهر لا يكون بعد الآن، والمستقبل وما قبل 2000 والقيم الفاسدة 422 | إيجابي وسلبي | مدير النظام | Pest: `CaseStudies/EditDisbursedTest.php` |
| البند: صندوق أو محافظة أو محافظة الدراسة، والمعطّل المحفوظ يبقى وغيره من المعطّلات 422، ودراسة بلا محافظة تبقى بلا محافظة، والمساوي لمحافظتها يُخزَّن NULL | إيجابي وسلبي | مدير النظام | Pest: `CaseStudies/EditDisbursedTest.php` |
| المبلغ أو التاريخ الجديد يظهر في شهره وبنده من الكشف الشهري، وينتقل الترحيل معه | إيجابي | مدير النظام | Pest: `Budgets/BudgetReportTest.php` + `Flows/EditDisbursedStudyFlowTest.php` + `CaseStudies/EditDisbursedTest.php` |
| مراسلة الدراسة تتحدّث بنفس رقمها وتاريخها (السطر والإجمالي والعملة والسبب المشتق)، والسبب والصفة المكتوبان يدوياً يبقيان، وهوية أو جوال لا تحملهما الدراسة لا يُمحيان، وغير الحالية لا تتغير، وتاريخ بعد يوم مراسلة جماعية وعملة دراسة في مراسلة جماعية مرفوضان، ولا بيانات شخصية في التدقيق | إيجابي وسلبي | مدير النظام | Pest: `Correspondences/LetterRefreshTest.php` |
| حفظان متزامنان لدراستين في مراسلة جماعية واحدة يبقيان الإجمالي صحيحاً | إيجابي | مدير النظام | Pest: `Correspondences/LetterRefreshConcurrencyTest.php` |
| القصة كاملة: صرف ثم مراسلة ثم تعديل البيانات والمال، ثم الكشف الشهري والمراسلة والتدقيق | إيجابي | مدير النظام | Pest: `Flows/EditDisbursedStudyFlowTest.php` |
| تعديل دراسة مصروفة من المتصفح: تنبيه المراسلة، ورسالة برقمها، والمبلغ الجديد تحت الرقم نفسه، ونموذج قديم بعد زر الرجوع يُرفض ولا يغيّر المبلغ، وزر «إعادة تحميل الصفحة» يعيد القيم الحالية فينجح التصحيح | إيجابي وسلبي | مدير النظام | Playwright: `edit-disbursed.spec.ts` |
| الصفحة: البند المعطّل محدَّد، وخطأ `status` ظاهر ومعه زر إعادة التحميل، ولا تُرسل حقول المال إن لم تتغير أو عادت كما كانت، وتنبيه المغادرة يشمل المبلغ، والقراءة فقط بلا صلاحية | إيجابي وسلبي | مدير النظام / باحث | Vitest: `case-studies/edit.test.tsx` |
| دراسة بتاريخ سابق: رقم صادر من سنته و`created_at` و`letter_date` بذلك اليوم والتدقيق بالوقت الفعلي؛ وتاريخ في المستقبل أو قبل الحد أو ناقص يُرفض بلا كتابة | إيجابي/سلبي | مدخل بيانات | Pest: `CaseStudies/PickedDatesTest.php`، Vitest: `case-studies/create.test.tsx`، Playwright: `replace-person.spec.ts` |
| استبدال الاسم: المصروفة تحفظ المبلغ والبند والتاريخ والمحافظة، وقيد الانتظار تأخذ محافظة الاسم الجديد، والمراسلة الفردية أو الجماعية تتحدّث برقمها وتبقى الصفة المكتوبة يدوياً، والمراسلة القديمة لا تخلط بيانات الاسمين عند صرف جديد بتاريخ سابق، والتدقيق أرقام والعرض أسماء | إيجابي | مدير النظام | Pest: `Flows/ReplaceStudyPersonFlowTest.php` + `CaseStudies/ReplacePersonTest.php` + `ReplacePersonSearchTest.php`، Vitest: `replace-person-button.test.tsx`، Playwright: `replace-person.spec.ts` |
| استبدال مرفوض: الاسم نفسه، ومحذوف، وصاحب تغيّر منذ فتح الصفحة، ودراسة مرفوضة، ومصروفة بلا صلاحيات المال، واسم بلا جنس على دراسة لها كتاب فردي | سلبي | مدخل بيانات | Pest: `CaseStudies/ReplacePersonTest.php` |

## 4. الاعتماد والصرف

| السيناريو | النوع | الدور | التغطية |
|---|---|---|---|
| البحث برقم الصادر ثم الصرف بنافذة التأكيد | إيجابي | معتمد صرف | Playwright: `approval.spec.ts` + Pest: `Flows/CaseStudyFlowTest.php` |
| الصرف بلا مبلغ يُمنع | سلبي | معتمد صرف | Playwright: `approval.spec.ts` |
| الرفض يتطلب سبباً | سلبي | معتمد صرف | Playwright: `approval.spec.ts` |
| التراجع غير متاح للمعتمد | سلبي | معتمد صرف | Playwright: `approval.spec.ts` |
| التراجع بسبب للمدير فقط | إيجابي | مدير النظام | Playwright: `approval.spec.ts` |
| الباحث لا يدخل شاشة الاعتماد (403) | سلبي | باحث | Playwright: `approval.spec.ts` |
| انتقالات الحالة والتزامن | سلبي | معتمد صرف | Pest: `tests/Feature/Disbursements` |
| «صرف جديد» من صفحة الدراسة بمبلغ آخر، فتنشأ دراسة جديدة مصروفة والأصلية لا تتغير | إيجابي | مدير النظام | Playwright: `repeat-disbursement.spec.ts` + Pest: `CaseStudies/RepeatDisbursementTest.php` + `Flows/RepeatDisbursementFlowTest.php` |
| «صرف جديد» لدراسة ناقصة يفتح النموذج المعبّأ `?from` بدل النافذة | إيجابي | مدير النظام | Playwright: `repeat-disbursement.spec.ts` |
| فشل تحميل رصيد البند في نافذة «صرف جديد» يُظهر رسالة وزر «إعادة المحاولة» ويبقى التأكيد معطّلاً | سلبي | مدير النظام | Vitest: `repeat-button.test.tsx` |
| مستخدم يملك `case_studies.view` فقط يرى الدراسة بلا زر «صرف جديد» والخادم يرد 403 على الطلب | سلبي | مشاهد دراسات | Playwright: `repeat-disbursement.spec.ts` |
| رفض الصرف المكرر بعد إضافة صرف أو حذف دراسة مصروفة برسالة واحدة تطلب إعادة التحميل | سلبي | مدير النظام | Pest: `CaseStudies/RepeatDisbursementTest.php` |
| «صرف جديد» من تبويب دراسات الحالة (موبايل) يفتح النافذة، وبدون صلاحية الإنشاء لا يظهر | إيجابي وسلبي | مدير النظام ومستعلم | Playwright: `repeat-disbursement.spec.ts` + Vitest: `repeat-button.test.tsx` |
| رفض غير المصروفة والمحذوفة وشخص محذوف ومصدر ناقص، و403 لكل صلاحية ناقصة، والتراجع الكامل إن فشل الصرف | سلبي | معتمد صرف | Pest: `CaseStudies/RepeatDisbursementTest.php` |
| صرف بتاريخ شهر سابق يُحتسب على موازنة ذلك الشهر، وبدون تاريخ فاللحظة الحالية؛ وتراجع ثم صرف بتاريخ يجعل المراسلة القديمة حالية يحدّث مبلغها ومجموعها، ومراسلة جماعية بعملة أخرى ترفض الصرف | إيجابي/سلبي | مدير الصرف | Pest: `CaseStudies/PickedDatesTest.php`، Vitest: `disbursements/dialogs.test.tsx` |

## 5. إعدادات الكتاب

| السيناريو | النوع | الدور | التغطية |
|---|---|---|---|
| لا يوجد قسم «المرسل إليه» في كتاب الدراسة (له قسم مستقل للمراسلة)، وحفظ الموقّع | إيجابي | مدير النظام | Playwright: `settings.spec.ts` |
| الصفحة 403 بلا `settings.manage` | سلبي | باحث | Playwright: `settings.spec.ts` |
| توقيع الكتب: الاسم فوق والمسمّى تحته موسّطان على بعضهما عند الهامش الأيسر، ومنصب المرسل إليه في المراسلة يبدأ تحت أول الاسم (#377) | إيجابي | لا ينطبق | Pest: `Unit/Services/Pdf/CaseStudyLetterRendererTest.php`، `CorrespondenceRendererTest.php`، `ExternalCaseBatchRendererTest.php` |
| ضبط رقم الصادر التالي (رفع فقط) | إيجابي/سلبي | مدير النظام | Pest: `tests/Feature/Admin` |
| رفع صورة الترويسة يطبعها في كل الكتب فوراً بنسبة أبعادها، واختيار الورقة البيضاء يبقي الصورة محفوظة، والقائمة في الشاشة تتبع الوضع الجديد | إيجابي | مدير النظام | Pest: `LetterSettingsTest`، `LetterheadDataTest`، `CorrespondenceRendererTest` + Vitest: `letter-settings/index.test.tsx` |

## 6. التصدير

| السيناريو | النوع | الدور | التغطية |
|---|---|---|---|
| تصدير الهيكل Excel بنوع xlsx | إيجابي | مدير النظام | Playwright: `exports.spec.ts` + Pest: `tests/Feature/Export` |
| زر التصدير غير ظاهر بلا `persons.export` | سلبي | معتمد صرف | Playwright: `exports.spec.ts` |
| حدود التصدير المتزامن والساعي | سلبي | أي مستخدم | Pest: `tests/Feature/Export` |
| قيد تدقيق التصدير يُكتب بعدد الصفوف الفعلية ولو انقطع البث بعد خروج بيانات، ولا قيد إن لم يخرج صف، وتجاهل انقطاع العميل أثناء البث (#268) | إيجابي/سلبي | مدير النظام | Pest: `tests/Feature/Export/ExportManagerTest.php` |
| فشل إرسال Job عرض الشخص لا يحجز مفتاح منع التكرار، فيُدقَّق العرض التالي، والعرض المكرر بعد نجاح الإرسال يُدقَّق مرة واحدة (#268) | سلبي/إيجابي | باحث | Pest: `tests/Feature/Persons/PersonViewDedupeTest.php` |

## 7. حالات خارج الهيكل (حالات إنسانية)

| السيناريو | النوع | الدور | التغطية |
|---|---|---|---|
| إضافة حالة وطباعة الكتاب | إيجابي | موظف محافظة أ | Playwright: `external-cases.spec.ts` + Pest: `Flows/ExternalCaseFlowTest.php` |
| هوية من أعضاء الهيكل تُمنع برسالة «من أعضاء الهيكل» | سلبي | موظف محافظة أ | Playwright: `external-cases.spec.ts` + Pest: `tests/Feature/ExternalCases` |
| حالة محافظة أخرى وكتابها وتعديلها 403 بالرابط المباشر | سلبي | موظف محافظة ب | Playwright: `external-cases.spec.ts` + Pest: `Flows/ExternalCaseFlowTest.php` |
| القائمة والإضافة 403 بلا الصلاحية | سلبي | مستعلم فقط | Playwright: `external-cases.spec.ts` |
| إنشاء كشف بعد نافذة التأكيد، والإلغاء لا ينشئ شيئاً، ويظهر في القائمة (#206) | إيجابي | موظف محافظة أ | تم: Playwright: `external-case-batches.spec.ts` + Pest: `Flows/ExternalCaseBatchFlowTest.php` |
| إنشاء كشف: مستخدم بصلاحية كل المحافظات يختار المحافظة، ومستخدم المحافظة مقيّد بمحافظته، ورفض محافظة غير مسموحة (#327) | إيجابي/سلبي | مدير النظام | تم: Playwright: `external-case-batches.spec.ts` + Pest: `ExternalCaseBatchCreateTest` و`Flows/ExternalCaseBatchFlowTest.php` |
| صفحة الكشف وتنزيل PDF وExcel (حالة الرد ونوع المحتوى) (#206) | إيجابي | موظف محافظة أ | تم: Playwright: `external-case-batches.spec.ts` + Pest: `ExternalCaseBatchPdfTest` و`ExternalCaseBatchExcelTest` |
| كشف محافظة أخرى وتنزيلاته، وقائمة الكشوف بلا صلاحية: 403 (#206) | سلبي | موظف محافظة ب، مستعلم فقط | تم: Playwright: `external-case-batches.spec.ts` + Pest: `ExternalCaseBatchPagesTest` |
| اختيار «حالات إنسانية» والبحث برقم صادرها والصرف بتأكيد داخل التطبيق (#207) | إيجابي | مدير النظام | تم: Playwright: `external-case-batches.spec.ts` + Pest: `Flows/ExternalCaseDisbursementFlowTest.php` |
| رفض حالة بسبب إجباري، وحالة بلا كشف بلا أزرار (#207) | إيجابي/سلبي | مدير النظام | تم: Playwright: `external-case-batches.spec.ts` + Pest: `ExternalDisbursementTest.php` |
| بطاقة حالة محافظة أخرى 403 بالرابط المباشر (#207) | سلبي | موظف محافظة ب | تم: Playwright: `external-case-batches.spec.ts` + Pest: `ExternalDisbursementTest.php` |
| التراجع للأدمن فقط بسبب، وانتقال غير مسموح أو بلا كشف أو بلا مبلغ يُرفض (#207) | سلبي | معتمد صرف، أدمن | تم: Pest: `ExternalDisbursementTest.php` |
| تصدير قائمة الحالات الإنسانية بفلاترها، وتصدير متزامن 429، وبلا صلاحية 403 (#207) | إيجابي/سلبي | موظف محافظة | تم: Pest: `ExternalCaseListExportTest.php` |
| أرقام «حالات إنسانية» في لوحة التحكم منفصلة وبكل عملة على حدة (#207) | إيجابي | من يرى كل المحافظات | تم: Pest: `DashboardExternalStatsTest.php` |

## 8. رابط الطلبات العام للأعضاء

| السيناريو | النوع | الدور | التغطية |
|---|---|---|---|
| تحقق بهوية أو رقم تذكرة خاطئ يعطي الرسالة نفسها، وهوية محافظة أخرى كذلك (#213) | سلبي | عضو (زائر) | Playwright: `intake.spec.ts` + Pest: `tests/Feature/Intake/PublicIntakeVerifyTest.php` |
| ثلاث هويات خاطئة تُلغي التذكرة فيفشل حتى الصحيح بعدها (#213) | سلبي | عضو (زائر) | Playwright: `intake.spec.ts` + Pest: `PublicIntakeVerifyTest.php` |
| الفورم يُفتح معبّأً ببيانات العضو من السجل، والحفظ ينتهي بصفحة الشكر والتذكرة مستعملة ولا تعاد (#213، #241) | إيجابي | عضو (زائر) | Playwright: `intake.spec.ts` + Pest: `Flows/PublicIntakeFlowTest.php` |
| التذكرة تنقفل على أول هوية تنجح عليها: الهوية نفسها تنجح مرة ثانية، وهوية ثانية من المحافظة نفسها تفشل بالرسالة الموحّدة وتُحسب من المحاولات الثلاث (#241) | سلبي | عضو (زائر) | Playwright: `intake.spec.ts` + Pest: `PublicIntakeVerifyTest.php`، `Flows/PublicIntakeFlowTest.php` |
| سباق هويتين على تذكرة واحدة: واحدة فقط تنربط، والخاسرة تفشل وتُحسب (الربط تحت قفل الصف) (#241) | سلبي | عضو (زائر) | Pest: `PublicIntakeVerifyTest.php` |
| الحفظ يرفض تذكرة مربوطة بشخص آخر ولا يصرفها (#241) | سلبي | عضو (زائر) | Pest: `PublicIntakeSubmitTest.php` |
| التقديم عبر الرابط مرة واحدة لكل هوية للأبد: طلب سابق مرفوض أو مرسل بكتاب أو مرفوض قديم بلا `active_person_id` يمنع تقديماً جديداً بتذكرة أخرى بالرسالة العامة نفسها، والتذكرة لا تقبل هوية ثانية، والرفض لا يفرّغ `active_person_id` (#265) | سلبي | عضو (زائر)، حساب محافظة | Pest: `PublicIntakeSubmitTest.php` + `Flows/PublicIntakeFlowTest.php` + `Explain/MemberRequestExplainTest.php` + Playwright: `governorate-letters.spec.ts` |
| من له دراسة حالة غير محذوفة، بأي حالة، لا يتحقق ولا يحفظ عبر الرابط العام: الرسالة العامة نفسها، والمحاولة تُحسب على التذكرة، والدراسة المحذوفة لا تمنع، ودراسة أُدخلت بعد فتح الفورم تمنع الحفظ | سلبي/إيجابي | عضو (زائر) | Pest: `PublicIntakeVerifyTest.php` + `PublicIntakeSubmitTest.php` + `Explain/RepeatDisbursementExplainTest.php` |
| صفحة الفورم تحمل بيانات الشخص المتحقق منه وحده بأعمدة صريحة، `no-store`، ولا يتغير سجل الشخص (#241) | إيجابي | عضو (زائر) | Pest: `PublicIntakeSubmitTest.php` |
| الفورم يعرض قيم التعبئة وتبقى قابلة للتعديل، وبعد خطأ تحقق تبقى القيم المكتوبة لا قيم التعبئة (#241) | إيجابي | عضو (زائر) | Vitest: `pages/intake/form.test.tsx` |
| إرسال الفورم ناقصاً يُبقي العضو في الفورم مع رسائل الحقول وكل ما كتبه ورسالة «لم يُرسل الطلب»، ولا تُصرف التذكرة، وإن انتهت مهلة التحقق تظهر رسالة انتهاء الصلاحية (#354) | سلبي | عضو (زائر) | Playwright: `intake.spec.ts` + Pest: `PublicIntakeSubmitTest.php` + Vitest: `pages/intake/form.test.tsx` |
| حقل الهوية: تلميح «رقم من 9 خانات» ورفض أي رقم غير 9 خانات في المتصفح بخطأ مضمّن قبل الإرسال (#241) | سلبي | عضو (زائر) | Playwright: `intake.spec.ts` + Vitest: `pages/intake/start.test.tsx` |
| فشل بأرقام تذكرة غير موجودة لا يُحسب على الهوية فلا يقفل العضو، والتذكرة الصحيحة تنجح بعدها من عنوان آخر (#269) | سلبي | عضو (زائر) | Pest: `PublicIntakeVerifyTest.php` + `Flows/PublicIntakeFlowTest.php` |
| فرملة المصدر: بعد 20 فشلاً في الساعة (أي هوية) يفشل كل تحقق من المصدر، ولا يتأثر مصدر آخر، وعناوين /64 لـ IPv6 تُحسب معاً (#269) | سلبي | عضو (زائر) | Pest: `PublicIntakeVerifyTest.php` |
| أرقام التذاكر الجديدة 10 خانات، والتذكرة الصادرة بـ 8 خانات ما زالت تنجح، والواجهة تقبل 8 إلى 10 (#269) | إيجابي | عضو (زائر) | Pest: `TicketCodeCodecTest.php`، `PublicIntakeVerifyTest.php` + Vitest: `intake-codes.test.ts`، `start.test.tsx` |
| مسارات النظام الداخلي 404 على النطاق العام، والمسارات العامة 404 على النطاق الرئيسي (#213) | سلبي | زائر | Playwright: `intake.spec.ts` + Pest: `PublicIntakeHostTest.php` |
| رسالة الإغلاق بعد صحة التذكرة فقط، والحدود، والترويسات و`no-store` (#213) | سلبي | عضو (زائر) | Pest: `PublicIntakeVerifyTest.php` + `PublicIntakeHostTest.php` |
| مراجعة المحافظة والمقارنة والاعتماد (#211) | إيجابي/سلبي | موظف محافظة | قيد التنفيذ |
| التذاكر والحصة الشهرية ووقف الاستقبال (#212) | إيجابي/سلبي | مدير النظام | قيد التنفيذ |
| المراسلة الفردية من صفحة الدراسة: حوار تأكيد ثم صفحة المراسلة، تعديل «تفاصيل الوضع»، «حفظ وطباعة» أكثر من مرة بنفس الرقم، ورقم الصادر من التسلسل نفسه (#247) | إيجابي | باحث | Playwright: `correspondences.spec.ts` + Pest: `Correspondences/CorrespondenceCreateTest.php` |
| الطباعة من صفحة المراسلة (#295): على الكمبيوتر يُنزَّل الـ PDF بعد كل «حفظ وطباعة»، وعلى الجهاز اللمسي (iOS Safari وأندرويد) لا تنزيل تلقائي بل زر «تحميل المراسلة» حتى يتغير حقل، ورفض التنزيل يُعرض برسالة | إيجابي | باحث | Vitest: `correspondences/edit.test.tsx` + Playwright: `correspondences.spec.ts` (الكمبيوتر) + يدوي (UAT) على آيفون سفاري |
| صفحة المراسلة (FR-LTR-12): تُعرض الحقول وما حولها من المطبوع، والحفظ يخزّن ما تغيّر ويملأ الفارغ من الصفة والهوية والجوال، وبلا تغيير لا يكتب شيئاً، ودون تغيير `updated_at` فلا تعود مراسلة قديمة حالية؛ قيد تدقيق بلا بيانات شخصية | إيجابي | باحث | Pest: `Correspondences/CorrespondenceEditTest.php` و`Flows/CorrespondenceEditFlowTest.php` + Vitest: `edit-payload.test.ts` |
| صفة المراسلة: الجديدة تأخذ صفة الدراسة وإلا صفة السجل؛ ولكل اسم في الجماعية حقل صفة وعمود «الصفة» في المطبوع؛ والمفرَّغة تبقى فارغة؛ وحفظان متزامنان لسطرين لا يضيّع أحدهما الآخر | إيجابي | باحث | Pest: `Persons/PersonRoleTitleServiceTest.php` و`Correspondences/CorrespondenceCreateTest.php` و`CorrespondenceEditConcurrencyTest.php` + Playwright: `correspondences.spec.ts` |
| الفردية بنموذج المالك: ترتيب الأسطر، المبلغ تحته خط، الجوال بعد الهوية، الجهة المرسلة بين قوسين، الناقص نقاط، والسبب المفرَّغ يطبع «الوضع التالي:» وثلاثة أسطر منقّطة | إيجابي | باحث | Pest: `Unit/Services/Pdf/CorrespondenceRendererTest.php` و`Unit/Services/CorrespondencePhraseBuilderTest.php` و`Unit/Services/Correspondences/LetterReasonTest.php` |
| الجماعية تذكر الجهات المرسلة بعد «الواردة أسماؤهم» (محافظة، محافظتان، لجنة)، وتملأ «الصفة» غير المخزَّنة من الهيكل وتترك المفرَّغة فارغة | إيجابي | باحث | Pest: `Correspondences/CorrespondenceReprintTest.php` |
| المراسلة ملف Word: النص نفسه، ملف سليم، الترويسة، `no-store`، قيد تدقيق، و403 بلا الصلاحية | إيجابي/سلبي | باحث | Pest: `Unit/Services/Word/CorrespondenceWordRendererTest.php` و`Correspondences/CorrespondenceReprintTest.php` و`Flows/CorrespondenceFlowTest.php` + Vitest: `correspondences/edit.test.tsx` + Playwright: `correspondences.spec.ts` |
| تغيير الجهة المرسلة لدراسة مصروفة يطلب إعادة طباعة مراسلتها دون كتابة شيء عليها | إيجابي | مدخل بيانات | Pest: `Correspondences/LetterRefreshTest.php` |
| رفض حفظ المراسلة: سطر من مراسلة أخرى، وسبب لجماعية، وصفة لمراسلة حالة إنسانية، وطول زائد (422)، و403 بلا `correspondences.create` أو خارج محافظة الحالة، و404 لمراسلة غير موجودة | سلبي | مستخدم بلا صلاحية / مستخدم محافظة | Pest: `Correspondences/CorrespondenceEditTest.php` + Playwright: `correspondences.spec.ts` |
| المراسلة الجماعية: اختيار المحافظة والعملة والدراسات، الإجمالي، صفحة المراسلة والصفات، إعادة الطباعة من القائمة (#247) | إيجابي | باحث | Playwright: `correspondences.spec.ts` + Pest: `Flows/CorrespondenceFlowTest.php` |
| رفض مراسلة من محافظتين أو عملتين أو لدراسة غير «تم الصرف» (#280 بدل شرط #247) أو بلا مبلغ، وعدد الدراسات الخاطئ للنوع (#247) | سلبي | باحث | Pest: `Correspondences/CorrespondenceCreateTest.php` |
| إعادة الطباعة لا تتغير بتعديل الإعدادات (مرسل إليه أو موقّع)، ولا يغيّرها إلا تعديل دراسة مصروفة تخصها (FR-LTR-11)، وتوقيعة واحدة حتى لمراسلة قديمة بموقّعين (#247) | إيجابي | باحث | Pest: `Correspondences/CorrespondenceReprintTest.php` |
| 403 لكل مسار مراسلة بلا صلاحيته، وملف بلا تخزين مؤقت وقيد تدقيق للطباعة (#247) | سلبي | مستخدم بلا صلاحية | Pest: `CorrespondenceCreateTest.php` و`CorrespondenceReprintTest.php` + Playwright: `correspondences.spec.ts` |
| صيغ الجنس وكلمات المبلغ والعملة | إيجابي | لا ينطبق | Pest: `Unit/Services/CorrespondencePhraseBuilderTest.php` و`Unit/Support/ArabicNumberWordsTest.php` |
| منع المراسلة والمرسل إليه غير محدَّد أو افتراضي، ورفض `<` و`>` ومحارف التحكم في السبب، وتكرار المعرّف، ودراسة محذوفة، و429 (#247) | سلبي | باحث | Pest: `Correspondences/CorrespondenceCreateTest.php` |
| نص الكتاب الفردي والجماعي والتوقيعة الواحدة، والمبلغ بالحروف في الفردية وحدها (طلب 2026-12-26) وبالأرقام في الجماعية، وعمود «الصفة»، والعناوين والاسم والمبلغ بخط عريض فعلي، و«تحية الوطن وبعد» في الوسط، وجمع المبالغ بلا float (#247) | إيجابي | لا ينطبق | Pest: `Unit/Services/Pdf/CorrespondenceRendererTest.php` و`Unit/Support/DecimalAmountTest.php` |
| فهارس قوائم المراسلات والدراسات المؤهلة (#247) | إيجابي | لا ينطبق | Pest: `Explain/CorrespondenceExplainTest.php` |
| منح صلاحيات المراسلة لأدوار طباعة الكتاب بالـ migration (#247) | إيجابي | مدير النظام | Pest: `Schema/GrantCorrespondencesMigrationTest.php` |
| مراسلات الساحة (#280): التحديد من قائمة الدراسات مقيّد بمحافظة وعملة أول دراسة، والمخالفة رمادية مع السبب، ويُمسح التحديد بتغيّر الفلتر | إيجابي | باحث | Playwright: `field-correspondence.spec.ts` + Vitest: `selection.test.ts` |
| مراسلات الساحة (#280): مراسلة جماعية من القائمة لدراستين ثم صفحتها و«حفظ وطباعة»، و«رجوع» إلى القائمة، ويظهر رقم المراسلة بجانب الدراسة بعدها | إيجابي | باحث | Playwright: `field-correspondence.spec.ts` + Pest: `Correspondences/FieldCorrespondenceTest.php` |
| مراسلات الساحة (#280): الدراسة قيد الانتظار بلا خانة تحديد، ورفض الخادم (422) لدراسة غير «تم الصرف» من أي مدخل | سلبي | باحث | Playwright: `field-correspondence.spec.ts` + Pest: `Correspondences/FieldCorrespondenceTest.php` و`CorrespondenceCreateTest.php` |
| مراسلات الساحة (#280): زر «إرسال مراسلة» لدراسة قيد الانتظار: الصرف ثم تأكيد المراسلة ثم صفحتها والـ PDF، وكل خطوة بقيد تدقيق | إيجابي | معتمد صرف | Playwright: `field-correspondence.spec.ts` + Pest: `Flows/CorrespondenceFlowTest.php` |
| مراسلات الساحة (#280): الزر معطّل مع السبب بدون `disbursements.approve`، ولا زر للمرفوضة أو بلا `correspondences.create` | سلبي | باحث | Playwright: `field-correspondence.spec.ts` + Pest: `Correspondences/FieldCorrespondenceTest.php` |
| مراسلات الساحة (#280): تسمية «مراسلات الساحة» بالقائمة الجانبية والعنوان والمسار | إيجابي | باحث | Playwright: `field-correspondence.spec.ts` |
| أيقونتا التعديل والحذف في قائمة الدراسات (#363): التعديل يفتح صفحة تعديل دراسة «قيد الانتظار» أو «تم الصرف»، والحذف بعد التأكيد يبقي المستخدم في القائمة بالفلاتر نفسها؛ والتعديل معطّل بسببه للمرفوضة، والحذف لـ«تم الصرف» بلا `disbursements.revert`، ولا تُرسمان بلا `case_studies.update`/`case_studies.delete` | إيجابي وسلبي | باحث / مدير | Playwright: `field-correspondence.spec.ts` + Vitest: `row-actions.test.tsx` + Pest: `CaseStudies/DeleteTest.php` و`Correspondences/FieldCorrespondenceTest.php` |
| حذف دراسة «تم الصرف» (طلب المالك 2026-12-21): يلزم `case_studies.delete` و`disbursements.revert` معاً (403 بدونه من الخادم)، وسبب إلزامي حتى 500 حرف (422)؛ الدراسة تُحذف حذفاً ناعماً وتُحذف مراسلتها وصفوف ربطها في المعاملة نفسها ويبقى رقم صادرها محجوزاً؛ مراسلة تشمل دراسات أخرى تمنع الحذف برسالة عربية؛ قيد التدقيق يحفظ السبب والمبلغ والعملة والبند ورقم وتاريخ المراسلة؛ ويخرج المبلغ من صرف شهر الصرف في الكشف الشهري فيكبر رصيد الشهر التالي (محافظة وصندوق)؛ وحوار الحذف يذكر عودة المبلغ للموازنة وحذف المراسلة ويطلب «سبب الحذف» لدراسة «تم الصرف» فقط | إيجابي وسلبي | مدير / مستخدم بحذف دون تراجع | Pest: `CaseStudies/DeleteDisbursedTest.php` و`Explain/CorrespondenceExplainTest.php` + Vitest: `delete-study-dialog.test.tsx` و`row-actions.test.tsx` + Playwright: `field-correspondence.spec.ts` |
| أيقونات الإجراءات في قائمة الدراسات (#363): عمود «إجراءات» بأيقونتين لكل صف: تحميل كتاب الدراسة PDF (بصلاحية `case_studies.print`)، وإرسال مراسلة (بصلاحية `correspondences.create`)؛ فتح حوار التأكيد من القائمة لدراسة «تم الصرف» ثم صفحة المراسلة و«رجوع» إلى القائمة، ودراسة «قيد الانتظار» تفتح صفحتها بحوار الصرف مفتوحاً (`?send=1`)، والأيقونة معطّلة مع السبب للمرفوضة وبلا `disbursements.approve` وقبل تحديد المرسل إليه، والنقر عليها لا يفتح الدراسة ولا يغيّر التحديد، ويُخفى العمود كله بلا الصلاحيتين | إيجابي وسلبي | باحث / معتمد صرف | Playwright: `field-correspondence.spec.ts` + Vitest: `row-actions.test.tsx` و`correspondence-button.test.tsx` + Pest: `Correspondences/FieldCorrespondenceTest.php` |
| مراسلة واحدة لكل دراسة والسبب من وصف الحالة (2026-12-16): الدراسة التي لها مراسلة ترفض مراسلة فردية وجماعية ثانية برسالة تسمّي رقمها، وتجوز مراسلة جديدة بعد تراجع الصرف وإعادته؛ الزر «طباعة المراسلة» برقمها، وأيقونة القائمة تطبع، وخانتها معطّلة وخارج «تحديد الكل»، وتغيب عن مرشحي الجماعية؛ لا حقل سبب في الحوار، والسبب من وصف الحالة ويُجمَّد على المراسلة، ووصف بطول 5000 حرف يطبع بتوقيع | إيجابي وسلبي | باحث | Playwright: `field-correspondence.spec.ts` + Pest: `Correspondences/CorrespondenceCreateTest.php` و`FieldCorrespondenceTest.php` و`Flows/CorrespondenceFlowTest.php` و`Explain/CorrespondenceExplainTest.php` و`Unit/Services/Correspondences/LetterReasonTest.php` + Vitest: `row-actions.test.tsx` و`correspondence-button.test.tsx` و`selection.test.ts` |
| قائمة الدراسات: أيقونات الصف الأربع على سطر واحد، والجدول يتّسع للشاشة بلا تمرير جانبي عند عرض 1280 و1366 و1536 (المُنشئ يُخفى تحت 1360) | إيجابي | مدير النظام | Playwright: `field-correspondence.spec.ts` |
| الحالات الإنسانية: أيقونات الصف الأربع (طباعة الكتاب، المراسلة، التعديل، الحذف) على سطر واحد بلا تمرير جانبي عند 1280 و1366 و1536 | إيجابي | مدير النظام | Playwright: `external-cases.spec.ts` + Vitest: `row-kit.test.tsx` و`row-actions.test.tsx` |
| مراسلة حالة إنسانية «تم الصرف» من أيقونة القائمة: حوار تأكيد ثم صفحة المراسلة و«حفظ وطباعة» و«رجوع» إلى القائمة المفلترة، وقد صارت الأيقونة طباعة للمراسلة؛ ومرة واحدة لكل حالة، وجديدة بعد تراجع الصرف وإعادته؛ و403 بلا `correspondences.create` ولحالة محافظة أخرى؛ والسجل بالمعرّفات فقط | إيجابي وسلبي | مدير النظام / مستخدم محافظة | Playwright: `external-cases.spec.ts` + Pest: `Correspondences/ExternalCaseCorrespondenceTest.php` و`Flows/ExternalCaseCorrespondenceFlowTest.php` و`Explain/ExternalCorrespondenceExplainTest.php` + Vitest: `correspondence-button.test.tsx` |
| الأيقونات معطّلة بسببها: «بالكشف» بلا `disbursements.approve`، و«جديدة» و«مرفوضة» («المراسلة بعد الصرف»)، والتعديل لحالة داخل كشف (الحذف مفتوح لكل حالة)؛ وحالة «تم الصرف» بلا جنس مسجّل أيقونتها وزر صفحتها معطّلان من البداية بسبب «جنس صاحب الحالة غير مسجّل» (والخادم يرفض كما كان)، وفحص وجود جدول المراسلات مرة واحدة على الأكثر في الطلب، وقبل تشغيل الهجرة لا تنكسر شاشات الدراسات ولا مراسلاتها | سلبي | مدير النظام | Pest: `ExternalCases/ExternalCaseRowActionsTest.php` و`Schema/CorrespondenceExternalCasesMigrationTest.php` + Vitest: `external-cases/row-kit.test.tsx` |
| حذف حالة إنسانية في أي مرحلة (جديدة أو بالكشف أو تم الصرف أو مرفوضة) بصلاحية `external_cases.delete` ونطاق المحافظة (403 بدونهما، 404 لحذف ثانٍ)، وسبب إلزامي حتى 500 حرف لحالة «تم الصرف» فقط (طلب المالك 2026-12-22)؛ مبلغ المصروفة يخرج من صرف شهر الصرف في تقرير الموازنة فيعود لموازنته ويكبر رصيد الشهر التالي (محافظة وصندوق)؛ الحالة تخرج من كشفها فيبقى الكشف برقمه وبباقي حالاته، وتُحذف آخر حالة كشفها معه ويبقى رقمه محجوزاً؛ وتُحذف مراسلتها ومراسلة تشمل حالات أخرى تمنع الحذف برسالة عربية؛ وقيد التدقيق يحفظ السبب والحالة والمبلغ والعملة والبند ورقم الكشف وتاريخه وهل حُذف معها ورقم وتاريخ المراسلة؛ وحوار الحذف يطلب «سبب الحذف» لـ«تم الصرف» فقط | إيجابي وسلبي | موظف المحافظة / مدير النظام | Pest: `ExternalCases/ExternalCaseDeleteTest.php` و`Flows/ExternalCaseFlowTest.php` + Vitest: `delete-case-dialog.test.tsx` و`row-kit.test.tsx` + Playwright: `external-cases.spec.ts` |
| حذف حالة إنسانية «تم الصرف» يلزمه `external_cases.delete` و`disbursements.revert` معاً (طلب المالك 2026-12-22): من يملك الأولى فقط يُرفض بـ403 ويبقى حذف الحالة الجديدة أو بالكشف مسموحاً له، ويُعاد الفحص على الصف المقفول لحالة صُرفت بعد تحميل الصفحة، وأيقونة صف القائمة تُعطَّل بملاحظة «delete_needs_revert»؛ وبعد حذف حالة من كشف تبقى صفحة الكشف وملف Excel بباقي الحالات فقط، ويهبط إجمالي المصروف في لوحة التحكم | إيجابي وسلبي | موظف محافظة بحذف دون تراجع / مدير النظام | Pest: `ExternalCases/ExternalCaseDeleteTest.php` و`ExternalCases/ExternalCaseBatchExcelTest.php` + Vitest: `row-kit.test.tsx` و`delete-case-dialog.test.tsx` |
| حذف حالة من القائمة يبقي المستخدم عليها بفلترها (`return=list`)، ويتجاهل Referer من مصدر آخر | إيجابي وسلبي | مدير النظام | Playwright: `external-cases.spec.ts` + Pest: `ExternalCases/ExternalCaseRowActionsTest.php` |
| تقرير جودة البيانات: رقم البند المرتبط يبقى مقروءاً عند مرور المؤشر عليه | إيجابي | مشاهد تقارير | Vitest: `quality-parts.test.ts` |

## 9. التقارير والإدارة

| السيناريو | النوع | الدور | التغطية |
|---|---|---|---|
| الدور الجاهز «موظف محافظة»: الصلاحيات بالضبط، وغياب الممنوعات، والإنشاء بالـ migration دون المساس بدور موجود (#235) | إيجابي/سلبي | موظف محافظة | Pest: `Authorization/GovernorateStaffRoleTest.php` |
| من فتح حساب المحافظة وكلمة المرور لمرة واحدة وتغييرها إلى رئيسية المحافظة وقائمة طلباتها وصفحة الطلب، وإعادة كل مسار آخر إلى البوابة (#254) | إيجابي | مدير النظام + حساب محافظة | Pest: `Flows/GovernorateStaffFlowTest.php` + Playwright: `governorate-portal.spec.ts` |
| migration الحصة تمنح `set_quota` لحاملي `manage` بلا مساس بأدوار أخرى، ويعكسها `down` (#245) | إيجابي | النظام | Pest: `Intake/IntakeGrantMigrationTest.php` |
| فتح حساب المحافظة وإعادة كلمة المرور والتفعيل والتعطيل مع التدقيق، ورفض حساب ثانٍ ومحافظة مغلقة وقاعدة المجموعة الجزئية (#254) | إيجابي/سلبي | مدير النظام | Pest: `Admin/GovernorateAccountsTest.php` + Playwright: `governorate-portal.spec.ts` |
| مسارات حسابات المحافظات 403 بلا `users.manage`، ومسارات البوابة 403 للموظف ولحساب بلا صلاحية (#254) | سلبي | مستخدم عادي، موظف، حساب محافظة | Pest: `Admin/GovernorateAccountRoutePermissionsTest.php` + `Governorate/AccountBoundaryTest.php` |
| حساب المحافظة يُعاد إلى بوابته من كل مسار للوحة الرئيسية (مشي على قائمة المسارات)، وطلب JSON يرجع 403 (#254) | سلبي | حساب محافظة | Pest: `Governorate/AccountBoundaryTest.php` |
| قائمة الطلبات لمحافظة الحساب فقط بفلاتر الحالة والفترة والبحث بالاسم، وصفحة الطلب، و404 لطلب محافظة أخرى (#254) | إيجابي/سلبي | حساب محافظة | Pest: `Governorate/MemberRequestPortalTest.php` + `MemberRequestPortalSearchTest.php` + Playwright: `governorate-portal.spec.ts` |
| migration التحويل تحوّل حاملي الدور إلى حسابات محافظات وتقلّص الدور، وتُعاد بأمان، وتتوقف بلا تغيير عند حسابين لمحافظة أو حساب بلا محافظة، وقاعدة حساب واحد لكل محافظة في القاعدة (#254) | إيجابي/سلبي | النظام | Pest: `Governorate/ConvertGovernorateStaffMigrationTest.php` |
| خطط الاستعلام: قائمة البوابة وفلاترها وبحثها وصفحة الطلب وقراءة حسابات المحافظات (#254) | أداء | النظام | Pest: `Explain/GovernorateAccountExplainTest.php` + `Explain/UserListExplainTest.php` |
| التوليد هو الحصة: التوليد يرفع الحصة الداخلية إلى المجموع ولا يخفضها، وكل توليد دفعة تشير إليها تذاكرها، ولا مسار حصة منفصل (#259) | إيجابي | مدير | Pest: `Intake/IntakeTicketServiceTest.php` + `Intake/IntakeHttpTest.php` |
| سجل التوليد مرتباً بالتاريخ الأحدث أولاً بعدد كل دفعة ومستعملها ومتبقيها ومن ولّدها، ويقتصر على محافظات المستخدم، وعرض تذاكر دفعة واحدة (#259) | إيجابي | مدير + مستخدم لوحة رئيسية مقيّد بمحافظة | Pest: `Intake/IntakeHttpTest.php` + `Intake/IntakeScopingTest.php` + Playwright: `intake.spec.ts` |
| من لا يملك `set_quota` يولّد فقط ضمن ما بقي من سقف سابق (422 بعده)، ومن يملكها يولّد بلا سقف، وظهور «المسموح لك» في الملخص (#259) | سلبي/إيجابي | مستخدم لوحة رئيسية مقيّد بمحافظة + مدير | Pest: `Intake/IntakeTicketServiceTest.php` + `Intake/IntakeHttpTest.php` |
| ملخص كل محافظة: المولّد والمستعمل مع شريط تقدم والفعّالة والمنتهية والملغاة، وبطاقات على الجوال، وزر «توليد تذاكر» بلا زر «الحصة» (#259) | إيجابي | مدير + مستخدم لوحة رئيسية مقيّد بمحافظة | Playwright: `intake.spec.ts` + Vitest: `lib/intake-codes.test.ts` |
| فهارس سجل التوليد وعدّ تذاكر الدفعات وقائمة تذاكر دفعة بلا مسح كامل (#259) | إيجابي | النظام | Pest: `Explain/IntakeBatchExplainTest.php` |
| قبول الطلب أو رفضه بسبب إجباري، مرة واحدة، ولطلب لم يُرسل فقط، مع التدقيق، و404 لمحافظة أخرى (#255) | إيجابي/سلبي | حساب محافظة | Pest: `Governorate/MemberRequestReviewTest.php` + Playwright: `governorate-letters.spec.ts` |
| إرسال الكتاب: رقم المحافظة والسنة، ربط الطلبات، نسخة الأسماء لا تتغير، طلب مرفوض أو مرسل أو من محافظة أخرى لا يدخل، وإرسالان لطلب واحد ينجح أحدهما (#255) | إيجابي/سلبي | حساب محافظة | Pest: `Governorate/GovernorateLetterTest.php` + `Flows/GovernorateLetterFlowTest.php` |
| قائمة الكتب المرسلة وصفحة الكتاب وطباعة PDF بـ `no-store` والتدقيق، و404 لكتاب محافظة أخرى و403 بلا الصلاحية (#255) | إيجابي/سلبي | حساب محافظة | Pest: `Governorate/GovernorateLetterTest.php` + Playwright: `governorate-letters.spec.ts` |
| نص كتاب المحافظة: «الموضوع: مساعدة مالية» وجملة المبلغ والعدد (عملة واحدة وعدة عملات وبلا مبلغ)، وتحميل Word من البوابة ومن «الكتب الواردة» بنوع المحتوى و`no-store` والتدقيق، ورفض الزائر والمحافظة الأخرى، دون استهلاك رقم كتاب جديد | إيجابي/سلبي | حساب محافظة، مدير النظام | Pest: `Governorate/GovernorateLetterWordTest.php` + `Unit/Services/Word/GovernorateLetterWordRendererTest.php` + Vitest: `word-download-button.test.tsx` + Playwright: `governorate-letters.spec.ts` |
| شاشة اختيار طلبات الكتاب: 25 في الصفحة، بحث بالاسم بقواعد البحث بالاسم، لا تظهر المرسلة ولا غير المقبولة ولا طلبات محافظة أخرى، واختيار من الصفحة الثانية يبقى عند الرجوع ويُرسل (#269) | إيجابي | حساب محافظة | Playwright: `governorate-letters.spec.ts` + Pest: `Governorate/LetterSelectionTest.php` |
| الكتب الواردة: الفلاتر والحالة المحسوبة وفتح أول مرة مرة واحدة والعدّاد وصفحة الطلب والطباعة، و403 بلا الصلاحيات (#255) | إيجابي/سلبي | مدير النظام | Pest: `Governorate/IncomingLettersTest.php` + Playwright: `governorate-letters.spec.ts` |
| إرسال الكتاب يحوّل كل طلب إلى دراسة «قيد الانتظار» بتسلسل أرقام الدراسات وجهة مرسلة هي المحافظة، وبيانات الأسرة والسكن من الطلب، وفروق السجل إلى «مراجعة البيانات» بلا تعديل للسجل، وطلب أضافته المحافظة بالمسار نفسه، وتراجع كامل عند تعذّر أحد الطلبات، وعدد ثابت من الاستعلامات (#211) | إيجابي/سلبي | المحافظة | Pest: `Governorate/LetterStudiesTest.php`, `Flows/GovernorateLetterFlowTest.php` + Playwright: `governorate-letters.spec.ts` (تمت المعالجة وظهور الدراسة في قيد الانتظار) |
| خطة استعلام صفحة الاختيار وعدّها وبحثها بالاسم لا تمسح الجدول (#269) | إيجابي | النظام | Pest: `Explain/MemberRequestExplainTest.php` |
| خطط الاستعلام لقوائم الكتب وعدّاد الجديد وطلبات المحافظة المقبولة غير المرسلة (#255) | أداء | النظام | Pest: `Explain/GovernorateLetterExplainTest.php` + `Explain/GovernorateAccountExplainTest.php` |
| الرئيسية بعد الدخول: أرقام الطلبات (رابط/يدوي/استيراد) والكتب وعند اللجنة والمصروف لكل عملة والموازنة، وحدّ الشهر بتوقيت العمل، والمتبقي السالب بلون التنبيه (#281) | إيجابي | حساب محافظة | Pest: `Governorate/GovernorateHomeTest.php` + `Flows/GovernorateHomeFlowTest.php` + Playwright: `governorate-home.spec.ts` |
| الرئيسية: موازنة المحافظة تطابق سطر تقرير الموازنة للمحافظة والشهر والعملة بحساب مقصور على السطر، وحد نهاية الشهر بتوقيت العمل، وكتاب شهر M صُرف في M+1 يُحسب في M عند اللجنة وفي M+1 في الموازنة (#281) | إيجابي | حساب محافظة | Pest: `Governorate/GovernorateHomeTest.php` |
| الرئيسية: 403 للموظف ومدير النظام، وعدم تسرب أرقام محافظة أخرى، وتجاهل أي معامل محافظة بالطلب (#281) | سلبي | موظف + حساب محافظة | Pest: `Governorate/GovernorateHomeTest.php` |
| فلتر «المصدر» وروابط أرقام الرئيسية إلى قائمة الطلبات بالشهر والمصدر والحالة (#281) | إيجابي | حساب محافظة | Pest: `Governorate/MemberRequestSourceFilterTest.php` + Vitest: `member-requests/index.test.tsx` |
| خطط استعلامات الرئيسية بفهارسها بلا مسح كامل (#281) | إيجابي | - | Pest: `Explain/GovernorateHomeExplainTest.php` |
| تسجيل تخصيص وتصحيح في دفتر موازنة محافظة، ورفض الصفر والتصحيح بلا ملاحظة، وقيد التدقيق، وأن الدفتر للإضافة فقط (#248) | إيجابي/سلبي | مدير النظام | Pest: `Budgets/GovernorateBudgetTest.php` + Playwright: `budgets.spec.ts` |
| تقرير الموازنات: مخصص ومصروف دراسات ومصروف إنساني ومتبقٍ لكل محافظة وعملة، وإجمالي لكل عملة بلا جمع عملات، تراكمي وبفترة (#248) | إيجابي | مدير النظام | Pest: `Budgets/BudgetReportTest.php` + `Unit/Budgets/BudgetCalculatorTest.php` + Playwright: `budgets.spec.ts` |
| تنبيه بطاقة الصرف عند تجاوز المتبقي دون منع الصرف، للدراسة وللحالة الإنسانية (#248) | إيجابي | مدقق الصرف | Pest: `Budgets/BudgetCardWarningTest.php` |
| تصدير تقرير الموازنات Excel وPDF بصلاحيتيه وتدقيقه (#248) | إيجابي/سلبي | مدير النظام | Pest: `Budgets/BudgetReportExportTest.php` |
| منح صلاحيتي الموازنات لمدير النظام بـ migration إضافية دون المساس بغيره، و403 لمن لا يملكهما (#248) | إيجابي/سلبي | مدير النظام + مشاهد | Pest: `Budgets/BudgetGrantMigrationTest.php` + Playwright: `budgets.spec.ts` |
| من التخصيص إلى الصرف وتنبيه البطاقة والتقرير والتصحيح والتصدير (#248) | إيجابي | مدير النظام | Pest: `Flows/GovernorateBudgetFlowTest.php` |
| استعلامات الموازنة بالفهارس: الدفتر المغطّي، `disbursed_at` للدراسات والحالات الإنسانية (#248) | إيجابي | | Pest: `Explain/BudgetExternalExplainTest.php` و`Explain/BudgetStudyExplainTest.php` |
| أرقام التقرير: أول شهر بلا ترحيل، والمتوفر = الشهري + المرحّل، والمتبقي = المتوفر + الرصيد الإضافي - المصروف (#276) | إيجابي | مدير النظام | Pest: `Unit/Budgets/BudgetCalculatorTest.php` + `Budgets/BudgetReportTest.php` |
| الترحيل التلقائي موجباً من شهر سابق وسالباً حين يزيد مصروفه على متوفره (#276) | إيجابي | مدير النظام | Pest: `Budgets/BudgetReportTest.php` |
| الرصيد الإضافي يزيد المتبقي، والتصحيح السالب بملاحظة ينقصه ويُرفض بلا ملاحظة (#276) | إيجابي/سلبي | مدير النظام | Pest: `Budgets/GovernorateBudgetTest.php` |
| صرف محمَّل على صندوق: يخرج من متبقي الصندوق لا المحافظة، وإرجاع الصرف يعيده ويمسح الصندوق (#276) | إيجابي | مدقق الصرف | Pest: `Budgets/BudgetFundDisbursementTest.php` |
| عملتان في شهر واحد لا تتداخلان ولا تُجمعان (#276) | إيجابي | مدير النظام | Pest: `Budgets/BudgetReportTest.php` |
| صفوف التقرير: المحافظات الفعّالة ثم الصناديق ثم «المجموع الكلي»، والمعطّل يظهر بأرقام غير صفرية فقط (#276) | إيجابي | مدير النظام | Pest: `Budgets/BudgetReportTest.php` |
| شاشة الموازنة الشهرية: الشبكة والحفظ بعدد الأسطر المكتوبة، وتغيير مبلغ غير صفري سابق بلا ملاحظة يُرفض (#276) | إيجابي/سلبي | مدير النظام | Pest: `Budgets/MonthlyBudgetTest.php` + Playwright: `budget-monthly.spec.ts` |
| إدارة الصناديق: إضافة وتعطيل وتفعيل بلا حذف، واسم فريد، وقيد التدقيق (#276) | إيجابي/سلبي | مدير النظام | Pest: `Budgets/BudgetFundTest.php` + Playwright: `budgets.spec.ts` |
| قائمة «البند» في صرف دراسة الحالة والحالة الإنسانية: الافتراضي محافظة السجل، ويُقبل صندوق فعّال فقط، ويُدقَّق `budget_fund_id` (#276) | إيجابي/سلبي | مدقق الصرف | Pest: `Budgets/BudgetFundDisbursementTest.php` + Playwright: `budget-monthly.spec.ts` |
| تنبيه البطاقة يقارن المبلغ بمتبقي البند المختار لا بمحافظة السجل، ولا يمنع الصرف (#276) | إيجابي | مدقق الصرف | Pest: `Budgets/BudgetCardWarningTest.php` |
| تصدير Excel: الأعمدة الثمانية وسطر «المجموع الكلي» والألوان (رأس أصفر غامق، الشهري أزرق فاتح، صفر المصروف والمتبقي برتقالي داكن) (#276) | إيجابي | مدير النظام | Pest: `Budgets/BudgetReportExportTest.php` |
| تصدير PDF: العنوان بالعملة والشهر والسنة، وسطر «التاريخ» فوقه، والألوان والحدود (#276) | إيجابي | مدير النظام | Pest: `Budgets/BudgetReportExportTest.php` |
| 403 للموازنة الشهرية والصناديق وحفظ الشهر بلا `budgets.manage`، وللتقرير بلا `budgets.view` (#276) | سلبي | مشاهد | Pest: `Budgets/MonthlyBudgetTest.php` + `Budgets/BudgetFundTest.php` + Playwright: `budget-monthly.spec.ts` |
| Playwright `budgets.spec.ts`: B1 فتح التقرير الشهري بالأعمدة الثمانية وسطر المجموع، B2 تبديل الشهر والعملة، B3 صفحة بند ورصيد إضافي وتصحيح، B4 شاشة الصناديق (إضافة وتعطيل)، B5 زرّا التصدير، B6 403 للمشاهد (#276) | إيجابي/سلبي | مدير النظام + مشاهد | Playwright: `budgets.spec.ts` |
| Playwright `budget-monthly.spec.ts`: M1 شبكة الموازنة الشهرية وحفظ مبالغ، M2 ظهور الترحيل في الشهر التالي، M3 قائمة «البند» في بطاقة صرف دراسة وحالة إنسانية، M4 تنبيه المتبقي من البند المختار، M5 403 لمن لا يملك `budgets.manage` (#276) | إيجابي/سلبي | مدير النظام + مدقق الصرف + مشاهد | Playwright: `budget-monthly.spec.ts` |
| اختيار محافظة أخرى في قائمة «البند» عند الصرف (دراسة وحالة إنسانية و«صرف جديد»): تُحمَّل عليها في التقرير الشهري والترحيل لا على محافظة السجل، ويُرفض صندوق ومحافظة معاً ومحافظة معطّلة أو مجهولة بـ 422، ويُمسح الاختيار عند التراجع ويُدقَّق (#359) | إيجابي/سلبي | مدقق الصرف | Pest: `Disbursements/DisbursementBudgetGovernorateTest.php` + `CaseStudies/RepeatDisbursementTest.php` + `Unit/Budgets/BudgetCalculatorTest.php` + Vitest: `dialogs.test.tsx` و`budget-line.test.ts` + Playwright: `budget-monthly.spec.ts` (M6) |
| عرض التقارير وتصديرها | إيجابي | مشاهد تقارير | Pest: `tests/Feature/Reports` |
| إدارة المستخدمين والأدوار وقاعدة المجموعة الجزئية | إيجابي/سلبي | مدير النظام | Pest: `tests/Feature/Admin` |
| سجل التدقيق | إيجابي | مدير النظام | Pest: `tests/Feature/Audit` |
| بطاقات اللوحة روابط: عدد صفوف كل قائمة يساوي رقم البطاقة ولو اختلف تاريخ الكتاب عن تاريخ الصرف أو الرفض أو الإنشاء، وحدود الشهر بتوقيت العمل (#242) | إيجابي | من يملك صلاحية القائمة | Pest: `Dashboard/DashboardCardLinksTest.php` + `Flows/DashboardCardLinksFlowTest.php` |
| فلتر «الفترة حسب» وفلتر «بحاجة مراجعة»: القيم المسموحة فقط ويُرفض غيرها (#242) | سلبي | من يملك صلاحية القائمة | Pest: `Dashboard/DashboardCardLinksTest.php` + `Explain/CaseStudyListExplainTest.php` و`ExternalCaseListExplainTest.php` و`PersonCaseStudyFilterExplainTest.php` |
| البطاقة بلا صلاحية القائمة تبقى عادية بلا رابط، والمسار يعطي 403 (#242) | سلبي | مشاهد تقارير | Vitest: `stats-cards.test.tsx` + Playwright: `dashboard-links.spec.ts` + Pest: `Flows/DashboardCardLinksFlowTest.php` |
| النقر على بطاقة يفتح القائمة المفلترة وتظهر فلاترها الفعالة (#242) | إيجابي | مدير النظام | Playwright: `dashboard-links.spec.ts` + Vitest: `stats-cards.test.tsx` |
| تفريغ سجل التدقيق: تأكيد كلمة المرور ثم كتابة «تفريغ» ثم يبقى قيد واحد بعدد المحذوف | إيجابي | سوبر أدمن | Playwright: `audit-wipe.spec.ts` + Pest: `Flows/AuditWipeFlowTest.php` و`tests/Feature/Audit/AuditWipeTest.php` + Vitest: `wipe-button.test.tsx` |
| التفريغ يعطي 403 لمدير النظام ولو يملك `audit.view`، ولا زر له، ويُمنع بلا كلمة مرور حديثة أو بكلمة تأكيد خاطئة، وحدّه 3 في الساعة | سلبي | مدير النظام + مستخدم عادي | Playwright: `audit-wipe.spec.ts` + Pest: `tests/Feature/Audit/AuditWipeTest.php` |
| عرض كل شاشة على الموبايل (360 و768): لا تمرير أفقي، وكل زر ورابط وحقل بارتفاع 44px على الأقل، وحقول الهوية والهاتف والصادر `inputmode=numeric`، وألا يغطي عنصرٌ مركزَ عنصرٍ آخر (فحص `elementFromPoint`)، على 360 و768 و1000 بيكسل، ولقطة كاملة لكل شاشة وعرض (#47) | إيجابي | موظف بكل الصلاحيات + حساب محافظة + زائر | `.github/workflows/mobile.yml` + `tests/mobile/screens.mjs` (الشاشات: الدخول، اللوحة، الأشخاص، دراسات الحالة، الصرف والمعلّقة، المراسلات، الحالات الخارجية والكشوف، الكتب الواردة، الموازنات، التقارير، الإدارة، الإعدادات، بوابة المحافظة، رابط الطلب العام، صفحات 403 و404 وعدم الاتصال) + يدوي (UAT) على أندرويد كروم وآيفون سفاري |
| تنزيل PDF وExcel من الموبايل: الترويسات صحيحة (attachment للإكسل، ونوع الملف، وno-store للتصدير)، والضغط على الزر على جهاز لمس يحفظ الملف في مكانه دون فتح تبويب فارغ (#47) | إيجابي | موظف الكشوف | `.github/workflows/mobile.yml` + `tests/mobile/screens.mjs` + Vitest: `download-button.test.ts` و`lib/download-save.test.ts` |
| هدف: درجة Lighthouse للموبايل لصفحة البحث 90 فأكثر؛ الخطوة استشارية ولا تفشل الـ CI، والدرجة الحالية 74 على بيئة الاختبار (#47) | هدف غير محقق | موظف الاستعلام | `.github/workflows/mobile.yml` + `tests/mobile/lighthouse.sh` |
| تقسيم الحزم (#292): حزم المكتبات الصغيرة تُدمج في حزمة `vendor`، وأدوات الفترة (مكتبة التقويم) تُحمَّل عند الحاجة فقط ولا تدخل تحميل صفحة الاستعلام؛ قبل: الدرجة 76، FCP و LCP 4.1 ثانية، TBT 110 ms، ونحو 50 طلب سكربت؛ بعد: القيم في وصف الـ PR من سجل CI (الخطوة استشارية) | إيجابي | كل الأدوار | Vitest: `date-range-picker.interaction.test.tsx` + E2E `date-picker.spec.ts` (زر الفترة بعد التحميل الكسول) + فحص ميزانية الـ JS الأولي 250 KB في البناء |
| صحة الكتاب المطبوع شكلاً ولغةً | إيجابي | باحث | يدوي (UAT) |
| حذف شخص له طلب محافظة بأي حالة يُرفض برسالة عربية، وبناء لقطة الكتاب لا ينهار إن غاب الشخص (#267) | سلبي | مدير النظام | Pest: `Persons/PersonWriteTest.php` + `Governorate/LetterSnapshotBuilderTest.php` |
| دراسة ناتجة عن طلب محافظة لشخص سجله بلا جنس ولا حالة اجتماعية يُطبع كتابها من بيانات الطلب، والتعديل و«صرف جديد» لا يمسحان ما ينقص السجل (#370) | إيجابي | المحافظة، مدخل الدراسات | Pest: `Governorate/LetterStudiesTest.php`, `CaseStudies/EditTest.php`, `CaseStudies/RepeatDisbursementTest.php` |
| تعديل الدراسة يحدّث اللقطة من السجل وتبقى الدراسة على محافظتها هي ولو انتقل الشخص (وقاطعها ومنطقتها كما في لقطتها)، ودراسة قيد الانتظار بلا محافظة تأخذ محافظة الشخص (#267) | إيجابي | مدخل الدراسات | Pest: `CaseStudies/EditTest.php` + `CaseStudies/EditDisbursedTest.php` |
| حذف محافظة يشير إليها أي سجل (دراسة، موازنة، حصة، تذكرة، طلب، كتاب، حالة إنسانية، دفعة) يُرفض برسالة «مستخدمة»، ومحافظة بلا مراجع تُحذف (#267) | سلبي | مدير الجداول المرجعية | Pest: `Admin/GovernorateGuardsTest.php` + `Explain/GovernorateGuardIndexesTest.php` |
| تعطيل محافظة لها حساب فعّال يُرفض برسالة عربية، ويُسمح بعد تعطيل الحساب (#267) | سلبي | مدير الجداول المرجعية | Pest: `Admin/GovernorateGuardsTest.php` |
| بطاقة الصرف تعرض كل دراسات الشخص الأخرى ولو كانت أحدث، وكتاب الـ PDF يبقى بالأقدم فقط (#267) | إيجابي | موظف الصرف | Pest: `Disbursements/DisbursementLookupTest.php` + `Explain/CaseStudyPreviousLettersExplainTest.php` |
| أرقام «هذا الشهر» في اللوحة تُعاد حسابها عند أول قراءة في شهر جديد دون كتابة ودون مجدول (#267) | إيجابي | من يملك التقارير | Pest: `Dashboard/StatsRefreshHookTest.php` |
| إنشاء حالة إنسانية متزامنة لهوية جديدة لا يعطي 500 بل يحدّث الشخص الذي سبق (#267) | سلبي | موظف المحافظة | Pest: `ExternalCases/ExternalPersonRaceTest.php` |
| تعديل حالة إنسانية بلا تغيير لا يكتب قيد تدقيق (#267) | سلبي | موظف المحافظة | Pest: `ExternalCases/ExternalCaseShowEditTest.php` |
| روابط الكتب الواردة بلا `prefetch` فلا يعلّمها مرور الماوس مقروءة (#267) | سلبي | مدير النظام | Vitest: `incoming-letters/no-prefetch.test.ts` |
| `DatePicker`: كتابة `يوم-شهر-سنة` أو اختيار يوم من التقويم (عربي RTL، أرقام إنجليزية، الأسبوع يبدأ السبت)، والقيمة المخفية `Y-m-d` بنفس اسم الحقل، وعودة التركيز للحقل بعد الاختيار أو Esc (#272) | إيجابي | كل الأدوار | Vitest: `date-picker.interaction.test.tsx` و`date-picker.test.ts` + Playwright: `date-picker.spec.ts` و`budgets.spec.ts` |
| `DatePicker`: رسالة الخطأ لتاريخ غير موجود، وتعطيل الأيام بعد اليوم لتاريخ الميلاد فقط، وأزرار «اليوم» و«مسح»، وقوائم الشهر والسنة (#272) | سلبي/إيجابي | كل الأدوار | Vitest: `date-picker.interaction.test.tsx` + `date-input.test.ts` |
| `DateRangePicker`: الاختصارات (اليوم، آخر 7 أيام، هذا الشهر، الشهر الماضي، هذه السنة) تطبّق الفترة فوراً وتغلق النافذة بلا «تطبيق»، واختيار الفترة من التقويم أو بالكتابة، و«تطبيق» لما يُختار من التقويم أو يُكتب و«مسح»، ورفض بداية بعد النهاية، وشهر واحد على الموبايل وشهران من md (#272) | إيجابي/سلبي | كل الأدوار | Vitest: `date-range-picker.interaction.test.tsx` و`date-calendar.test.ts` |
| فلتر الفترة باختصار (يُطبَّق بنقرة واحدة) يضع `date_from`/`date_to` في الرابط كما قبل، وبقية الشاشات تبعث نفس المعاملات (#272) | إيجابي | مدير النظام | Playwright: `date-picker.spec.ts` و`dashboard-links.spec.ts` + Vitest: `filter-bar.test.ts`. لا اختبار Pest جديد لأنه لا تغيير في الـ backend ولا في العقد مع السيرفر (`Y-m-d` بنفس الأسماء) |
| حساب المحافظة يضيف حالة بالهوية: تُعبَّأ بيانات الشخص من الهيكل (محافظة الحساب فقط)، ويكمل حجم الأسرة والسكن والوصف، وتُحفظ مقبولة مباشرة بلا تذكرة بمصدر «إضافة يدوية» وتظهر مع الطلبات المقبولة وفي «كتاب جديد» (#263) | إيجابي | حساب المحافظة | Pest: `GovernorateCaseAddTest` و`GovernorateCasesFlowTest` + Playwright: `governorate-cases.spec.ts` |
| حالة لشخص من خارج الهيكل: هوية غير موجودة تفتح حقول الشخص (الاسم والجنس والحالة الاجتماعية إجبارية)، وعند الحفظ يُضاف إلى هيكل محافظة الحساب بمصدر «حالة اجتماعية» مع الحالة المقبولة، ثم يصل بالكتاب إلى اللجنة كدراسة قيد الانتظار؛ والهوية التي لا تجتاز فحص الأرقام تُقبل بتنبيه وتُحفظ كما كُتبت | إيجابي | حساب المحافظة | Pest: `GovernorateCaseAddTest` و`GovernorateCasesFlowTest` + Playwright: `governorate-cases.spec.ts` |
| رفض إضافة هوية مسجَّلة في محافظة أخرى أو لشخص محذوف برسالة بلا اسم ولا محافظة، ورفض نص ليس هوية، ورفض من له طلب مفتوح (قيد المراجعة أو مقبول لم يُرسل)، والإضافة مرة أخرى بعد الرفض أو الإرسال (#263) | سلبي | حساب المحافظة | Pest: `GovernorateCaseAddTest` |
| المحافظة تضيف الشخص مرة واحدة في الشهر: دراسة في الشهر الحالي ترفض الإضافة وصف الاستيراد والكتاب (وطلبان لشخص واحد في كتاب)، والشهر التالي مسموح، وتعديل بياناته في النموذج يُحفظ على السجل نفسه بلا تكرار الشخص، بما فيه الاسم والهوية (هوية خاطئة أو لغيره تُرفض)، ولا يُكتب فوق من أُضيف أثناء الكتابة | إيجابي/سلبي | حساب المحافظة | Pest: `GovernorateCaseAddTest` و`GovernorateCaseImportTest` و`LetterStudiesTest` و`GovernorateCasesFlowTest` + Playwright: `governorate-cases.spec.ts` |
| استيراد حالات من إكسل: نموذج بالأعمدة نفسها يُبثّ بلا تخزين، ومعاينة بأخطاء الصفوف (هوية خارج المحافظة أو غير موجودة أو مكررة أو لها طلب مفتوح أو جنس ناقص)، وحفظ الكل أو لا شيء بمطابقة بصمة الملف (#263) | إيجابي/سلبي | حساب المحافظة | Pest: `GovernorateCaseImportTest` |
| فروقات الاسم والجوال والجنس في الإكسل عن الهيكل تُسجَّل في `data_reviews` (مصدر يدوي) عند اختيار «بياناتنا»، و«بيانات الملف» تُحفظ على سجل الشخص، والتدقيق بالأعداد وبصمة الملف بلا بيانات شخصية (#263) | إيجابي | حساب المحافظة | Pest: `GovernorateCaseImportTest` |
| مسارات إضافة الحالات واستيرادها ترجع 403 بلا `member_requests.add` ولمستخدم اللوحة الرئيسية (#263) | سلبي | حساب المحافظة / مستخدم اللوحة | Pest: `GovernorateCaseAddTest` و`GovernorateCaseImportTest` |
| الاستيراد (اللجنة والمحافظة): بعد الفحص يظهر عدد الصفوف المختلفة عن الهيكل حسب النوع (هوية غير موجودة، اسم مختلف، حقول أخرى) مع «عندنا» و«في الملف» للحقول المختلفة، واختيار جماعي ثم لكل صف (بياناتنا / بيانات الملف / تخطي)، والحفظ معطّل حتى يُختار لكل صف (#264) | إيجابي | سوبر أدمن + حساب المحافظة | Pest: `CaseImportDiffChoiceTest` و`GovernorateCaseImportTest` و`Flows/ImportDiffChoiceFlowTest.php` + Vitest: `import-diff.test.ts` + Playwright: `import-diff-choice.spec.ts` |
| الاستيراد (اللجنة والمحافظة): تصحيح الخلايا الفاشلة في صفحة الاستيراد نفسها (طلب المالك 2026-12-22): جدول الأخطاء فيه حقل لكل خلية خاطئة (قائمة لأعمدة القوائم ونص لغيرها)، «إعادة الفحص» تطبّق التصحيحات على الورقة المقروءة قبل التحليل، أي خطأ في صف غير مستثنى يمنع الحفظ (والاستثناء في الصف التالي)، التصحيحات تُربط بالرمز فتغيّرها بعد الفحص يرفض الحفظ، خلية خارج الملف أو مفتاح غير مسموح أو أكثر من الحد يرفض، والتدقيق يسجّل أعداداً فقط، والتصحيحات حقل JSON واحد (نص غير صالح أو غير UTF-8 يرفض) ولا تُحفظ في الجلسة بعد حفظ فاشل، وتبقى عند إعادة الفحص لنفس الملف، وقرار الصف يبقى فقط إذا لم يتغيّر فرقه | إيجابي/سلبي | سوبر أدمن + حساب المحافظة | Pest: `Unit/Import/ImportCorrectionsTest.php` و`CaseStudyImport/CaseImportCorrectionsTest.php` و`Governorate/GovernorateCaseImportCorrectionsTest.php` و`Flows/ImportCorrectionsFlowTest.php` + Vitest: `import-corrections.test.ts` و`import-diff.test.ts` و`import-preview.test.tsx` + Playwright: `import-corrections.spec.ts` |
| الاستيراد (اللجنة والمحافظة): استثناء صف فاشل (طلب المالك 2026-12-22، يعكس قاعدة «لا تخطّي لصف فيه خطأ»): زر «استثناء الصف» على كل صف فيه خطأ، والصف المستثنى ينتقل إلى «صفوف مستثناة» بزر «إرجاع»، والحفظ معطّل حتى «إعادة الفحص»، استثناء الصف الوحيد الفاشل يستورد الباقي، استثناء صف مكرر الهوية يحرّر الصف التالي، خطأ في صف غير مستثنى يمنع الحفظ، استثناء كل الصفوف أو صف ليس في الملف أو قائمة غير صالحة (JSON فاسد أو مكرر أو أكثر من 500 أو خارج 2 إلى 2000) يرفض، رمز الاستيراد يغطي الاستثناءات فتغييرها بعد الفحص يرفض (اللجنة)، التدقيق يسجّل العدد وأرقام الصفوف بلا قيم، النتيجة تذكر «استُثني N صف»، الحقل لا يدخل الجلسة بعد حفظ فاشل، و403 كما هو | إيجابي/سلبي | سوبر أدمن + حساب المحافظة | Pest: `Unit/Import/ImportExclusionsTest.php` و`CaseStudyImport/CaseImportExclusionsTest.php` و`Governorate/GovernorateCaseImportExclusionsTest.php` و`Flows/ImportExclusionsFlowTest.php` + Vitest: `import-exclusions.test.ts` و`import-preview.test.tsx` + Playwright: `import-exclusions.spec.ts` |
| «بيانات الملف» عند اللجنة (بصلاحية `persons.update` فقط، ويرفض الخادم اختياراً مزوّراً) تحدّث حقول الشخص المختلفة داخل transaction الاستيراد بقفل الصف وتدقيق لكل تغيير ورفع نسخة البيانات، وبدون `persons.create` تُتخطى الهوية غير الموجودة ولا يُمنع الحفظ؛ وحساب المحافظة يعدّل بها أفراد محافظته فقط، وعند «بياناتنا» يُفتح بند مراجعة بيانات واحد لكل فرق ولا يتكرر عند إعادة الاستيراد، والتخطي لا يُنشئ دراسة أو حالة ولا يغيّر الهيكل، والهوية غير الموجودة تُضاف أو تُتخطى عند اللجنة وتُتخطى فقط عند المحافظة (#264) | إيجابي | سوبر أدمن + حساب المحافظة | Pest: `CaseImportDiffChoiceTest` و`GovernorateCaseImportTest` |
| الخادم يعيد الفحص عند الحفظ ولا يثق بالعميل: صف مختلف بلا اختيار أو باختيار غير مسموح أو غير صالح يُرفض الحفظ كله بلا كتابة، وتخطي كل الصفوف مرفوض، واختيار «الملف» لهوية خارج المحافظة مرفوض، ولا تُخزَّن الاختيارات ولا القيم الشخصية في الجلسة أو الكاش (#264) | سلبي | سوبر أدمن + حساب المحافظة | Pest: `CaseImportDiffChoiceTest` و`GovernorateCaseImportTest` |
| جدول التذاكر يعرض من ولّد ومن استعمل (الاسم والهوية ورقم الطلب) ومن ألغى والمحاولات الفاشلة ووقت آخرها، والاسم والهوية «—» لمن لا يملك `persons.view` (#230) | إيجابي | مدير النظام، مستخدم بلا عرض الأشخاص | Pest: `tests/Feature/Intake/IntakeTicketHistoryTest.php` + `Flows/IntakeTicketHistoryFlowTest.php` + Playwright: `intake-ticket-history.spec.ts` |
| فلاتر التذاكر الجديدة: هوية الشخص، اسمه (أي ترتيب وأي جزء)، المستخدم الذي ولّد، وفترة الاستعمال بطرفيها؛ ورفض فلتر الشخص بلا `persons.view` وفترة معكوسة (#230) | إيجابي/سلبي | مدير النظام | Pest: `IntakeTicketHistoryTest.php`، `IntakeTicketNameSearchTest.php` + Playwright: `intake-ticket-history.spec.ts` + Explain: `IntakeTicketHistoryExplainTest.php` |
| السجل الزمني للتذكرة خاصية مؤجّلة: التوليد ضمن الدفعة، كشف الرقم، تعديل الملاحظة، المحاولات الفاشلة، الاستعمال، الإلغاء؛ و403 لتذكرة محافظة أخرى أو غير موجودة (#230) | إيجابي/سلبي | مدير النظام، مستخدم محافظة | Pest: `IntakeTicketHistoryTest.php` + Playwright: `intake-ticket-history.spec.ts` |
| المحاولة الفاشلة تحفظ العدد والوقت فقط والهوية المكتوبة لا تُحفظ في الجدول ولا التدقيق (#230) | سلبي | عضو (زائر) | Pest: `IntakeTicketHistoryTest.php` |
| تصدير «سجل التذاكر» بالفلاتر نفسها بلا أي رقم تذكرة، والاسم والهوية لمن يملك `persons.view`، والتدقيق بمفاتيح الفلاتر وعدد الصفوف فقط (#230) | إيجابي/سلبي | مدير النظام | Pest: `tests/Feature/Intake/IntakeTicketLogExportTest.php` + Playwright: `intake-ticket-history.spec.ts` |
| المرسل إليه لم يُحدَّد بعد (#313): إعدادات الكتاب تنبّه أن القيمة الافتراضية غير محفوظة، وأزرار المراسلة (صفحة الدراسة، قائمة الدراسات، مراسلات الساحة) معطّلة بتلميح يحيل للإعدادات لمن يملك `settings.manage` فقط، والخادم يبقى يرفض | سلبي | باحث / مدير النظام | Playwright: `correspondence-guards.spec.ts` + Pest: `Correspondences/RecipientNotSetTest.php` + Vitest: `recipient-hint.test.tsx` |
| زر «إنشاء المراسلة» الجماعية معطّل تحت دراستين مع تلميح، ويُفتح عند اختيار دراستين (#313) | سلبي | باحث | Playwright: `correspondence-guards.spec.ts` + Pest: `Correspondences/RecipientNotSetTest.php` |
| حساب بلا أي صلاحية يفتح اللوحة (200) ويرى رسالة أن الحساب لا يملك صلاحيات بعد وأن يتواصل مع مدير النظام (#313) | سلبي | حساب بلا صلاحيات | Pest: `Dashboard/NoPermissionsDashboardTest.php` + Vitest: `no-permissions.test.tsx` |
| أسماء ملفات التصدير (إكسل وPDF ونسخ البيانات وسجل التدقيق ومراجعات البيانات والأشخاص) تُختم بتوقيت المنظمة لا UTC (#313) | إيجابي | مدير النظام | Pest: `Export/ExportFileNameBusinessTimeTest.php` |
| المبلغ المقترح من المحافظة (#373): الإرسال يتطلب مبلغاً وعملة لكل طلب (أرقام عربية مقبولة، والخطأ يشير للطلب بترتيبه)، يُحفظ على الدراسة ويُجمَّد في الكتاب، يظهر للمحافظة وللجنة مع المجاميع وفي PDF وقائمة الانتظار وتصديرها، نافذة الاعتماد تُفتح معبّأة، ونتيجة كل طلب للمحافظة (بانتظار/اعتُمد/عُدّل/لم يُعتمد) محسوبة بلا N+1 وبلا سبب الرفض؛ «صرف جديد» وتعديل الدراسة والتقارير لا تمسّه ولا تعدّه | إيجابي/سلبي | حساب محافظة / معتمد الصرف / مدير النظام | Pest: `Governorate/ProposedAmountTest.php` + `Explain/LetterStudyExplainTest.php` + Vitest: `proposals.test.ts` و`proposal-list.test.tsx` و`dialogs.test.tsx` + Playwright: `governorate-letters.spec.ts` |
| الحالة الإنسانية تُنشأ «جديدة» ومرشّحة للكشف فوراً، ومسار القرار القديم 404، والتعديل قبل الكشف ينجح وبعده يُرفض بالرسالة الجديدة، وإنشاء الكشف يخسر بنظافة أمام حذف أو تعديل متزامن، ورابط قائمة بحالة `pending_governorate` يعطي رد التحقق لا 500 (#365) | إيجابي/سلبي | موظف المحافظة | Pest: `ExternalCases/ExternalCaseApprovalRuleTest.php` + Playwright: `external-cases.spec.ts` |
| migration #365: القيمة الافتراضية للمرحلة «جديدة»، والمرحلتان القديمتان تصيران «جديدة» بتحديث واحد دون المساس بـ `updated_at`، وحذف الصلاحية `external_cases.review` بروابطها، ودور يحمل اسمها القديم لا يكسر مصفوفة الأدوار (#365) | إيجابي | مدير النظام | Pest: `ExternalCases/DropGovernorateDecisionMigrationTest.php` |
| قيد التدقيق القديم يعرض «بانتظار المحافظة» و«غير معتمد من المحافظة» والصلاحية المحذوفة بالعربية بدل المفتاح الخام (#365) | إيجابي | مدقق | Pest: `Audit/AuditLegacyValuesTest.php` |
| بطاقة لوحة التحكم «حالات جديدة لم تدخل كشفاً» ورابطها يفتح القائمة بمرحلة «جديدة» (#365) | إيجابي | مدير النظام | Vitest: `dashboard/stats-cards.test.tsx` + Pest: `Dashboard/DashboardCardLinksTest.php` |
| الكتابة الجماعية لا تُخرج أحداً من فهرس الاسم (#385): ستة أشخاص على الأقل في دفعة واحدة، كل منهم يُوجد بالاسم المعتمد وبالكتابة الأخرى عبر البحث الفعلي، بعد `persons:fill-other-names`، وبعد `RecomputeSearchNamesJob`، وبعد استيراد ينشئ أشخاصاً أو يحدّث موجودين؛ وفحص معماري يمنع upsert على أعمدة الاسم؛ و`BulkUpdateByKey` أمر واحد لكل دفعة مع null وJSON | إيجابي | مدير النظام | Pest: `Persons/BulkNameIndexTest.php` + `Support/BulkUpdateByKeyTest.php` + `Arch/NameIndexWritesTest.php` |
| قائمة دراسات الحالة (طلب المالك 2026-12-22): مراسلة جماعية لدراسات من محافظتين بعملة واحدة (محافظتها فارغة ونصها بلا «من محافظة» وفيها عمود «المحافظة» وعرضها «عدة محافظات»)، ونص المحافظة الواحدة كما هو، وعملتان مرفوضة، و201 دراسة مرفوضة، وحذف جماعي (نجاح بقيد تدقيق لكل دراسة ورفع واحد للنسخة، السبب مطلوب لدراسة «تم الصرف»، دراسة مصروفة بلا `disbursements.revert` ترفض الدفعة كلها وتُسمّى، مراسلة مشتركة ترفضها، رجوع المبالغ إلى الموازنة وحذف المراسلات، 200 كحد أقصى، معرّفات غير صالحة أو محذوفة، 403 بلا الصلاحية)، و`per_page` بقيمتي 100 و200 وما فوق 200 يرفض، وحجم الصفحة في العنوان، وإطار الجدول `relative`، وحذف مراسلة جماعية مع كل دراساتها (مرة واحدة في التدقيق) ورفض تحديد جزء منها بتسمية الدراسات الأخرى، واستعلام واحد لمراسلات الدفعة، ومعرّفات متداخلة أو صفر ترفض بـ 422، ومراسلة مختلطة لا تعدّ محافظة واحدة مع دراسة بلا محافظة خلطاً و«—» في خانة الفراغ، وعدد المراسلات في حوار الحذف | إيجابي/سلبي | مدير النظام + باحث | Pest: `CaseStudies/BulkDeleteTest.php` و`Flows/CaseListBulkFlowTest.php` و`Correspondences/CorrespondenceCreateTest.php` و`Correspondences/CorrespondenceReprintTest.php` و`CaseStudies/ListTest.php` و`Explain/CorrespondenceExplainTest.php` + Vitest: `selection.test.ts` و`selection-bar.test.tsx` و`bulk-delete-dialog.test.tsx` + Playwright: `case-list-bulk.spec.ts` و`field-correspondence.spec.ts` |
| دمج قائمة المجالس التنظيمية `persons:merge-list` (طلب المالك): التشغيل التجريبي لا يكتب ولا يطبع اسماً أو هوية أو جوالاً وتظهر فيه أعداد كل المسارات، الاسم المعتمد يبقى والاسم المختلف يُضاف بديلاً ويُوجد بالبحث الفعلي، قواعد الجوال والعنوان والدور، محافظة الجديد من الكتلة أو العمود وبند عند عدم الحسم، الهوية غير الصالحة والناقصة تُحلّ بالاسم مع الجوال أو الهوية القريبة وإلا تُنشأ بلا هوية ببند مراجعة، الهوية المكررة بأسماء مختلفة، جوال مشترك لا يفتح بنداً، اسم مطابق يفتح بنداً، تعارض محافظة الموجود يفتح بنداً ولا يغيّره، التشغيل الثاني لا يغيّر شيئاً، قيود التدقيق ورفع `data_version`، وخطة EXPLAIN بلا مسح كامل | إيجابي وسلبي | مدير النظام (أمر على الخادم) | Pest: `Councils/CouncilsMergeTest.php` + `Councils/CouncilsMergeRulesTest.php` + `Councils/CouncilsMergeSearchTest.php` + `Explain/CouncilsMergeExplainTest.php` |
| «بيانات الملف» افتراضي لكل صف مختلف يسمح بها (طلب المالك 2026-12-22): الصف الذي لا يسمح بها (بلا صلاحية تعديل الأشخاص) يبقى اختياره إلزامياً، واستيراد المحافظة والهوية غير الموجودة بلا تغيير، وإعادة الفحص تُبقي اختيار «بياناتنا» الصريح، وزر «بيانات الملف للكل» يضبطها على الصفوف التي تسمح بها ويترك غيرها | إيجابي/سلبي | سوبر أدمن + حساب المحافظة | Vitest: `import-diff.test.ts` + Playwright: `import-diff-choice.spec.ts` (طلب المالك 2026-12-22) |
| اختلاف محافظة الملف عن محافظة الشخص والملف بلا قاطع ولا منطقة: الصف يعرض «بيانات الملف» مع جملة التنبيه، والاختيار لا يغيّر محافظة الشخص ولا قاطعه ولا منطقته ويأخذ الحقول المختلفة الأخرى من الملف، وتُسجَّل الدراسة (والقطة) على محافظة الملف ويُحسب مبلغها في موازنة الشهر لمحافظة الملف، و«بياناتنا» تبقيها على محافظة الشخص، ومكان الملف المتسق يحدّث الشخص كما كان، والتدقيق يعدّ الدراسات (طلب المالك 2026-12-22) | إيجابي | سوبر أدمن | Pest: `CaseImportFileGovernorateTest` |

## 10. تثبيت التطبيق وتحديثه (PWA)

| السيناريو | النوع | الدور | التغطية |
|---|---|---|---|
| عرض التثبيت: الزر في الترويسة وبطاقة «تثبيت» (حوار على المكتب وورقة سفلية على الجوال بأزرار 44px)، و«تثبيت» يفتح طلب المتصفح (#424) | إيجابي | كل مستخدم | Playwright: `pwa-widget.spec.ts` (1280 و360، فاتح وداكن) + Vitest: `pwa-widget.test.tsx` |
| «لاحقاً» تُسكت عرض التثبيت 14 يوماً وتبقى بعد إعادة التحميل، ويبقى مدخلا قائمة الحساب وقسم «التطبيق» في صفحة المظهر (#424) | إيجابي | كل مستخدم | Playwright: `pwa-widget.spec.ts` + Vitest: `pwa-status.test.ts`، `pwa-widget.test.tsx` |
| حدث التثبيت يُلتقط عند تشغيل التطبيق، فيظهر بند القائمة ولو فُتحت بعده (#424) | إيجابي | كل مستخدم | Vitest: `pwa-status.test.ts`، `pwa-widget.test.tsx` + Playwright: `pwa-widget.spec.ts` |
| iPhone/iPad: خطوتان مرقّمتان بلا زر تثبيت، و«فهمت» تخفيها نهائياً (#424) | إيجابي | كل مستخدم | Playwright: `pwa-widget.spec.ts` + Vitest: `pwa-status.test.ts` |
| التطبيق المثبّت لا يُعرض عليه التثبيت، وقسم «التطبيق» يذكر أنه مثبّت (#424) | سلبي | كل مستخدم | Playwright: `pwa-widget.spec.ts` + Vitest: `pwa-status.test.ts` |
| نسخة أحدث منشورة: «تحديث متوفر» وإشعار لمرة واحدة، وإعادة التحميل بزر «تحديث الآن» وحده؛ لا تحديث تلقائي، ولا عرض حين تطابق النسخة أو يفشل جلب الملف (#424) | إيجابي/سلبي | كل مستخدم | Playwright: `pwa-widget.spec.ts` + Vitest: `app-version.test.ts`، `pwa-status.test.ts`، `pwa-widget.test.tsx` |
| التحديث مع تعديلات غير محفوظة: البطاقة تنبّه والمتصفح يسأل قبل المغادرة والمكتوب يبقى (#424) | سلبي | مدير النظام | Playwright: `pwa-widget.spec.ts` |
| رابط الطلبات العام: لا أداة ولا manifest ولا service worker (#424) | سلبي | عضو (زائر) | Playwright: `pwa-widget.spec.ts` |
| دورة حياة service worker مثبّتة: `registerType` و`injectRegister` و`skipWaiting` و`clientsClaim` (#424) | إيجابي | النظام | Vitest: `scripts/pwa-config.test.ts` |

## 11. فحص الكشوفات (FR-SC)

| السيناريو | النوع | الدور | التغطية |
|---|---|---|---|
| كشف بأسماء فقط: «يحتاج تأكيد» لتشابه الأسماء، ثم اختيار الشخص وإعادة الفحص، ثم تنزيل الورقتين، مع قيود التدقيق بالأعداد | إيجابي | من يملك صلاحيتي العرض والتصدير | Pest: `Flows/SheetCheckFlowTest.php` |
| المتصفح: رفع الكشف واختيار المرشح والتنزيل، وعرض 360px بلا تمرير أفقي وأهداف 44px، والوضع الليلي ولوحة المفاتيح | إيجابي | من يملك صلاحيتي العرض والتصدير | Playwright: `sheet-check.spec.ts` |
| عرض 360px: شريط الأزرار ملاصق لشريط التنقل في أول الصفحة وآخرها، ولا يغطي آخر ما فوقه | إيجابي | كل من يفتح الصفحة | Playwright: `sheet-check.spec.ts` |
| 403 بلا `case_studies.view` أو `persons.view`، والتنزيل بلا `case_studies.export`، وحساب المحافظة والزائر | سلبي | مستخدم ناقص الصلاحية | Pest: `SheetCheck/SheetCheckRoutesTest.php` + Playwright: `sheet-check.spec.ts` |
| لا شيء يُحفظ على القرص، `no-store`، بصمة ملف مختلفة 422، وما لا يُعرض من الحالات الإنسانية لا يظهر في الرد | سلبي | — | Pest: `SheetCheck/SheetCheckRoutesTest.php` |
| ملف Excel: ورقتان وثالثة عند «يحتاج تأكيد»، العناوين، الهويات نص، الترتيب، وقيد تصدير واحد | إيجابي | من يملك التصدير | Pest: `SheetCheck/SheetCheckExportTest.php` |
| قراءة الملف (ورقة مخفية، خلايا مدمجة ومعادلات وتواريخ، تجاوز الحدود، ملف تالف أو فارغ) ومعرفة الأعمدة والأسطر | إيجابي وسلبي | — | Pest: `SheetCheck/SheetFileReaderTest.php` و`Unit/Services/SheetCheck/SheetColumnDetectorTest.php` و`SheetRowParserTest.php` |
| المطابقة: الهوية والاسم وقرب الأسماء والمستلم المشابه والحالات المحجوبة والمكرر، والسجلان وأسماء الدراسة المجمَّدة | إيجابي وسلبي | — | Pest: `Unit/Services/SheetCheck/SheetRowResolverTest.php` و`SheetNameMatcherTest.php` و`SheetNameIndexTest.php` و`SheetRelatedPeopleTest.php` و`SheetCheck/SheetPeopleFinderTest.php` |
| الهوية تحسم أولاً: اسم العائلة أولاً يُربط، والأب وابنه لا يُخلطان، ومن له الاسم تماماً يغلب اسماً يخالفه بحرف | إيجابي وسلبي | — | Pest: `Unit/Services/SheetCheck/SheetRowResolverTest.php` و`SheetNameMatcherTest.php` |
| اسم أقصر أو أطول باسم في الوسط بلا هوية: يُربط عند شخص واحد، ويبقى سؤالاً عند محافظة أخرى أو شخص ثانٍ أو هوية أو اسم من كلمتين | إيجابي وسلبي | — | Pest: `Unit/Services/SheetCheck/SheetRowResolverTest.php` و`SheetNameMatcherTest.php` |
| هوية صحيحة لا يحملها أحد والمستلم مسجَّل بهوية صحيحة أخرى: «يحتاج تأكيد» | سلبي | — | Pest: `Unit/Services/SheetCheck/SheetRowResolverTest.php` |
| هوية سقطت أصفارها من السجل تُعرف، ومن اسمه اسم السطر لا يزاحمه الأقارب في العشرة القريبة | إيجابي | — | Pest: `SheetCheck/SheetPeopleFinderTest.php` و`Unit/Services/SheetCheck/SheetRelatedPeopleTest.php` |
| التكرار: سطر ثالث يُقارن بكل ما سبق، والأب وابنه تحت هوية غير مسجلة شخصان، واختيار المستخدم لا يغيّر بيانات السطر المحسوب | إيجابي وسلبي | — | Pest: `Unit/Services/SheetCheck/SheetDuplicateResolverTest.php` |
| كل قراءات الفحص بفهرس (Q21-Q30) | إيجابي | النظام | Pest: `Explain/SheetCheckExplainTest.php` |
| الشاشة: تصحيح الأعمدة، وزر التحديث بعد الاختيار، وتنبيه المراجعة قبل التنزيل، وترقيم النتائج | إيجابي | — | Vitest: `sheet-check/index.test.tsx` و`sheet-check.test.ts` و`download.test.ts` |

## 12. الكشوفات المحفوظة (FR-SL)

| السيناريو | النوع | الدور | التغطية |
|---|---|---|---|
| فحص ثم حفظ دون إضافة أحد، إضافة غير الموجودين، حسم الاختلافات، اختيار صاحب سطر وفك ربطه، تعديل سطر، تنزيل، حذف سطر وحذف الكشف دون حذف أحد | إيجابي | من يملك كل الصلاحيات | Pest: `Flows/SavedListFlowTest.php` |
| المتصفح: الفحص والحفظ والإضافة وحسم الاختلاف، عرض 360px، و403 لصاحب العرض فقط | إيجابي وسلبي | من يدير الكشوفات ومن يعرضها | Playwright: `saved-lists.spec.ts` |
| عرض 360px: شريط الأزرار ملاصق لشريط التنقل في أول الصفحة وآخرها، ولا يغطي آخر ما فوقه | إيجابي | كل من يفتح الصفحة | Playwright: `saved-lists.spec.ts` |
| كل مسار بدون إحدى صلاحياته 403، والزائر 401، وحساب المحافظة 403، وما لا يوجد 404 | سلبي | مستخدم ناقص الصلاحية | Pest: `SavedLists/SavedListRoutesTest.php` |
| رفض الحفظ: نتيجة قديمة، ملف تغير، اسم مستعمل، ورقة محفوظة، حفظ آخر يجري، وربط بشخص محذوف، ومدخلات غير صالحة، وحد 429 | سلبي | — | Pest: `SavedLists/SavedListRoutesTest.php` |
| الحفظ لا يكتب في الهيكل، وإضافة غير الموجودين: الأعداد، التكرار، تعذر الإضافة، التوقف في منتصف العمل، إعادة المطابقة، والبحث بالاسم يجد المضاف | إيجابي وسلبي | — | Pest: `SavedLists/SaveTest.php` |
| أفعال السطر: الربط والإضافة وبلا رقم الهوية والفك والتعديل وإعادة المطابقة (ومنها تغيير اسم سطر مربوط بالاسم، وبقاء الاسم المقصوص) والحذف | إيجابي وسلبي | — | Pest: `SavedLists/RowActionsTest.php` |
| الاختلافات: ما يُعد اختلافاً، وعرض قيمتي الملف والهيكل، واعتماد المختار، وما لا يمكن اعتماده، وإكمال الناقص، وإبقاء بيانات الهيكل | إيجابي وسلبي | من يدير الكشوفات | Pest: `SavedLists/DifferencesTest.php` |
| أعداد المساعدات، والحالات الإنسانية المحجوبة، وتدقيق بلا أسماء | إيجابي وسلبي | — | Pest: `SavedLists/AidTest.php` |
| ملف Excel: العناوين والخلايا، الهوية والجوال نصاً، أعمدة المساعدة بصلاحيتها، قيد تصدير واحد | إيجابي | من يملك `persons.export` | Pest: `SavedLists/SavedListExportTest.php` |
| الـ migrations: up وdown ومنح الصلاحيتين لمدير النظام وحده | إيجابي | النظام | Pest: `SavedLists/SavedListMigrationTest.php` |
| 5,000 اسم جديد: الحفظ ثم الإضافة، كل منهما ضمن حد الزمن والذاكرة وعدد الجمل | إيجابي | النظام | Pest: `SavedLists/SavedListSizeTest.php` |
| قواعد قرار السطر والتكرار | إيجابي وسلبي | — | Pest: `Unit/Services/SavedLists/` |
| القراءات بفهرس (Q31-Q37 وتحديث الأسطر) | إيجابي | النظام | Pest: `Explain/SavedListExplainTest.php` |
| الشاشات: الفحص، والكشف، وحوار التأكيد | إيجابي | — | Vitest: صفحات `saved-lists` |
| تاريخ ناقص أو غير موجود في حوار التاريخ يُرفض برسالة عربية ويبقى التاريخ المحفوظ | سلبي | من يدير الكشوفات | Pest: `SavedLists/SavedListRoutesTest.php` |
| بحث التأكيد: حرف واحد أو أكثر من 12 رقماً لا يعرض أحداً ويذكر السبب، وأكثر من 25 نتيجة يُذكر عددها | إيجابي وسلبي | من يدير الكشوفات | Pest: `SavedLists/RowActionsTest.php` |
| تفريغ التاريخ يفرغ نص خلية الملف معه (الشاشة وExcel)، والنص غير المقروء يبقى إن لم يُكتب تاريخ | إيجابي وسلبي | من يدير الكشوفات | Pest: `SavedLists/RowActionsTest.php` و`SavedListExportTest.php` |
| إضافة بلا رقم الهوية ولم يعد أحد يحمله: يُطلب إغلاق النافذة وفتح السطر من جديد | سلبي | من يدير الكشوفات | Pest: `SavedLists/RowActionsTest.php` |
| أعمدة «مكان الاستشهاد» و«سبب الاستشهاد» و«طريقة الاستشهاد» و«العمر عند الاستشهاد» وتاريخ الميلاد لا تُقرأ تاريخاً، و«جوال ولي الأمر» لا يُؤخذ جوالاً لصاحب السطر | سلبي | — | Pest: `Unit/Services/SheetCheck/SheetProfileColumnsTest.php` |
| اسم القريب وهويته لا تُؤخذ لصاحب السطر، ولا يُؤخذ جوال بعد اسم غريب | سلبي | — | Pest: `Unit/Services/SheetCheck/SheetProfileColumnsTest.php` |
| كشف للأرامل أو الأيتام: عنوان عمود الاسم يحدد أصحاب الكشف | إيجابي | — | Pest: `Unit/Services/SheetCheck/SheetProfileColumnsTest.php` |
| «الشهيد» و«القائد/» و«ش/» قبل الاسم لا تدخل فيه، وعنوان مجموعة داخل الكشف لا يُعد شخصاً ويظهر مع الأسطر التي لم تُقرأ، وفحص الكشوفات يبقى كما هو | إيجابي وسلبي | — | Pest: `Unit/Services/SheetCheck/SheetRowParserTest.php` |
| تأكيد الأعمدة قبل الحفظ: كل عمود مأخوذ بحرفه وعنوانه ومثال، وزر الحفظ مغلق حتى التأشير على «الأعمدة صحيحة» ويعود مغلقاً بعد إغلاق النافذة | إيجابي وسلبي | من يدير الكشوفات | Vitest: `saved-lists/create.test.tsx`، Playwright: `saved-lists.spec.ts` |
| ملف Excel: اسم الورقة هو اسم الكشف بما يقبله Excel، والهوية غير الصحيحة المحفوظة في الهيكل تظهر | إيجابي | من يملك `persons.export` | Pest: `SavedLists/SavedListExportTest.php` |
| «اسم اليتيم» أو «اسم الطالب» يتصدر الكشف حين تكون فيه عدة أعمدة أسماء، وعنوان الأعمدة لا يُخلط بنماذج أو جدول آخر أعلى الكشف ولا بصف بيانات ولا بتوقيعات تحته، والاسم الحركي لا يحل محل الاسم | إيجابي وسلبي | — | Pest: `Unit/Services/SheetCheck/SheetProfileColumnsTest.php` |
| الجوال ورقم الهوية خلف اسم شخص آخر (مقدم الطلب، المندوب، الموظف، المستلم، المستفيد، المسؤول، جهة الاتصال، الأب) لا يُؤخذان لصاحب السطر | سلبي | — | Pest: `Unit/Services/SheetCheck/SheetProfileColumnsTest.php` |
| رقم ولقب مخاطبة قبل الاسم يسقطان، وعنوان مجموعة داخل الكشف يظهر مع الأسطر التي لم تُقرأ، والاسم الحقيقي الذي يشبه العنوان يبقى | إيجابي وسلبي | — | Pest: `Unit/Services/SheetCheck/SheetRowParserTest.php` |
| سطر فيه اسم فقط (حين تكون هذه الأسطر أقل من نصف الكشف وبحد 20)، أو اسم فيه رقم أو «مجهول» أو «زوجة فلان»، يحتاج اختياراً ولا يُعد «غير موجود» | سلبي | — | Pest: `Unit/Services/SavedLists/` |
| عمود ثانٍ بعنوان عمود الاسم: تنبيه قبل الحفظ بحرفه، ولا تنبيه إن اختلف العنوانان | إيجابي وسلبي | من يدير الكشوفات | Vitest: `saved-lists/create.test.tsx` |

## 13. فحص الكشوفات على الهيكل (FR-ST)

| السيناريو | النوع | الدور | التغطية |
|---|---|---|---|
| رفع كشف ثم قراءة التقرير ثم تنزيله بأوراقه، مع قيد تصدير واحد | إيجابي | من يملك العرض والتصدير | Pest: `Flows/StructureCheckFlowTest.php` |
| مطابق، ومختلف بقيمتي الملف والهيكل، وغير موجود، ويحتاج اختيار بالأسماء المحتملة، والمكرر بأسطره | إيجابي | من يملك `persons.view` | Pest: `StructureCheck/StructureCheckTest.php` |
| لا يُكتب شيء في الهيكل ولا على القرص، و`no-store`، وتدقيق بالأعداد دون أسماء، وملف تالف 422 | إيجابي وسلبي | — | Pest: `StructureCheck/StructureCheckTest.php` |
| 403 بلا `persons.view`، والتنزيل بلا `persons.export`، والزائر 401 | سلبي | مستخدم ناقص الصلاحية | Pest: `StructureCheck/StructureCheckTest.php` |
| المتصفح: الفحص والفلترة بحقل مختلف والتنزيل، وعرض 360px بلا تمرير أفقي، ومن لا يملك التصدير لا يرى زر التنزيل | إيجابي وسلبي | مدير النظام ومستعلم فقط | Playwright: `structure-check.spec.ts` |
| الشاشة: قيمتا الملف والهيكل، والفلاتر، والبحث | إيجابي | — | Vitest: `structure-check/index.test.tsx` و`structure-check.test.ts` |

## 14. بيانات الشهداء (FR-MAR)

| السيناريو | النوع | الدور | التغطية |
|---|---|---|---|
| استيراد القوائم بأشكالها الخمسة، وعمودا الهوية والجوال المتشابهان، وعمود التاريخ بلا عنوان، والعناوين في الصف الثالث، والصفوف الفارغة | إيجابي | المشرف التقني | Pest: `Martyrs/ImportMartyrsCommandTest.php` |
| `--max-serial`، والتشغيل التجريبي لا يكتب، وتشغيل ثانٍ لا يضيف، ورقم تحقق خاطئ محفوظ، وتواريخ نصية، وصفوف بلا هوية، والمخرجات بلا اسم أو هوية أو جوال | إيجابي وسلبي | المشرف التقني | Pest: `Martyrs/ImportMartyrsCommandTest.php` |
| ملف ليس xlsx، وورقتان، وبلا عناوين، ومحافظة غير معروفة | سلبي | المشرف التقني | Pest: `Martyrs/ImportMartyrsCommandTest.php` |
| الرتب والحالة الاجتماعية والجنس والهوية والجوال | إيجابي وسلبي | — | Pest: `Services/Martyrs/Import/MartyrValueParserTest.php` |
| القصة كاملة: سجل، ثم تحديث من الرابط العام، ثم اعتماد، ورفض لسجل آخر | إيجابي | الأسرة ثم مدير النظام | Pest: `Flows/MartyrRecordsFlowTest.php` |
| الرابط العام: هوية غير موجودة، وتحديث مرة واحدة برسالة واحدة بعده، وفشل التحقق لا يستهلكها، وحدود الطلبات، و`no-store` | إيجابي وسلبي | زائر | Pest: `Martyrs/Public*Test.php` |
| اللوحة: القائمة والبحث والإضافة والتعديل والاعتماد والرفض والتصدير، و403 بلا الصلاحية | إيجابي وسلبي | مدير النظام ومستخدم ناقص الصلاحية | Pest: `Martyrs/Admin*Test.php` |
| سجل هويته ناقصة أو رقم التحقق فيها خاطئ: علامة في القائمة، وتنبيه في صفحته، وفلتر يطابق حساب النظام | إيجابي وسلبي | مدير النظام | Pest: `Martyrs/AdminMartyrRecordsTest.php`، Vitest: `martyrs/index.test.tsx` و`show.test.tsx` |
| المتصفح: رحلة الأسرة ثم المراجعة | إيجابي | زائر ومدير النظام | Playwright: `martyr-records.spec.ts` |
