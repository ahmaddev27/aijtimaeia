# نموذج البيانات وقواعد الاستيراد والدمج (DATA_MODEL)

> **المرجع الملزم** لكل من ينفّذ الـ Migrations والـ Models والاستيراد والتطبيع واستعلامات البحث.
> مصدره الخطة المعتمدة (الأقسام 3 و4 و6 و7 و9 و11 و13). أي تعارض بين هذا الملف والكود يُعالج بتعديل أحدهما في نفس الـ PR.
>
> **قاعدة سلامة البيانات:** هذا الملف لا يحتوي أي بيانات حقيقية. الأرقام الواردة هي أرقام إجمالية من تحليل الملفات فقط. الأمثلة كلها وهمية، والهويات والجوالات تُكتب بصيغة نمطية مثل `‹VALID›` أو `059XXXXXXX`. اختبارات الوحدة تولّد الهويات الصحيحة بدالة مساعدة (factory) ولا تكتبها حرفياً.

## فهرس المحتويات

1. نظرة عامة ومخطط العلاقات
2. الاتفاقيات
3. الجداول
4. الـ Enums
5. مواصفات التطبيع
6. خوارزمية الاستيراد والدمج
7. أنماط الاستعلام والفهارس
8. مواصفة مفاتيح الكاش
9. الخصوصية والاحتفاظ بالبيانات
10. قرارات التصميم
11. ثغرات وتناقضات في الخطة

---

## 1. نظرة عامة ومخطط العلاقات

### 1.1 نظرة عامة

يدير النظام سجلاً موحداً لحوالي 100 ألف شخص (≈97,916 بعد الدمج) مجمّعين من ثلاثة ملفات إكسيل، ويبني عليه دورة دراسة الحالة (إنشاء، اعتماد وصرف، رفض). المبادئ الحاكمة:

- **الهوية الوطنية مفتاح الدمج** (9 أرقام مع خانة تحقق). الأشخاص بلا هوية صالحة يُخزَّنون ويُطابَقون بآلية بديلة (القسم 6.9).
- **لا تعارض صامت:** الحقل الموجود لا يُستبدل. الملف اللاحق يملأ الفراغ فقط، وكل اختلاف يذهب إلى `data_reviews` مع المصدرين.
- **كل صف إكسيل يُتتبَّع** في `source_records` (الملف، الشيت، رقم السطر، البيانات الأصلية، hash)، وهذا ما يجعل إعادة التشغيل آمنة (idempotent).
- **أسماء الجداول المرجعية** (محافظة، قاطع، منطقة، مهمة، لجنة) تُقرأ من الكاش كخريطة `id → name`، وليس بـ JOIN.
- **لا ملفات مولّدة على السيرفر.** لا يوجد في النموذج أي عمود يشير إلى ملف على القرص. صورة الترويسة (إن وُجدت) تُخزَّن داخل قاعدة البيانات في `settings`.

### 1.2 مخطط العلاقات (ER)

```mermaid
erDiagram
    governorates ||--o{ sectors : "has"
    sectors ||--o{ regions : "has"
    governorates ||--o{ persons : "located in"
    sectors ||--o{ persons : "located in"
    regions ||--o{ persons : "located in"
    org_tasks ||--o{ persons : "main task"
    persons ||--o{ person_roles : "has"
    org_tasks ||--o{ person_roles : "resolved task"
    committees ||--o{ person_roles : "member of"
    persons ||--o{ case_studies : "subject of"
    saved_lists ||--o{ saved_list_files : "read from"
    saved_lists ||--o{ saved_list_rows : "holds"
    saved_list_files ||--o{ saved_list_rows : "wrote"
    persons |o--o{ saved_list_rows : "is meant by"
    governorates ||--o{ case_studies : "reporting"
    users ||--o{ persons : "created or updated"
    users ||--o{ case_studies : "created or disbursed or rejected"
    users ||--o{ users : "created_by"
    users ||--o{ import_runs : "started_by"
    import_runs ||--o{ source_records : "produced"
    import_runs ||--o{ data_reviews : "raised"
    persons ||--o{ source_records : "resolved to"
    persons ||--o{ data_reviews : "about"
    source_records ||--o{ data_reviews : "incoming row"
    users ||--o{ data_reviews : "resolved_by"
    lookup_aliases }o--o| governorates : "target when type=governorate"
    lookup_aliases }o--o| sectors : "target when type=sector"
    lookup_aliases }o--o| regions : "target when type=region"
    lookup_aliases }o--o| org_tasks : "target when type=org_task"
    lookup_aliases }o--o| committees : "target when type=committee"

    governorates {
        smallint id PK
        varchar name
        varchar name_normalized UK
    }
    sectors {
        smallint id PK
        smallint governorate_id FK
        varchar name_normalized
    }
    regions {
        int id PK
        smallint sector_id FK
        varchar name_normalized
    }
    org_tasks {
        int id PK
        varchar name_normalized UK
    }
    committees {
        smallint id PK
        varchar name_normalized UK
    }
    lookup_aliases {
        int id PK
        varchar type
        bigint scope_id
        varchar alias_normalized
        int target_id
    }
    persons {
        bigint id PK
        varchar national_id UK
        varchar id_status
        varchar full_name
        varchar search_name
        char phone_primary
        smallint governorate_id FK
        smallint sector_id FK
        int region_id FK
        int org_task_id FK
        datetime deleted_at
    }
    person_roles {
        bigint id PK
        bigint person_id FK
        varchar source
        varchar title_normalized
        smallint committee_id FK
        int org_task_id FK
    }
    import_runs {
        bigint id PK
        varchar status
        bigint started_by FK
    }
    source_records {
        bigint id PK
        bigint import_run_id FK
        varchar source
        varchar sheet_name
        int row_number
        char row_hash
        bigint person_id FK
    }
    data_reviews {
        bigint id PK
        varchar type
        varchar status
        bigint person_id FK
        bigint source_record_id FK
        char review_key UK
    }
    case_studies {
        bigint id PK
        bigint person_id FK
        int outgoing_number
        smallint outgoing_year
        varchar status
        json person_snapshot
        smallint governorate_id FK
        datetime deleted_at
    }
    document_sequences {
        int id PK
        varchar name
        smallint year
        int last_number
    }
    settings {
        int id PK
        varchar key UK
        longtext value
    }
    users {
        bigint id PK
        varchar username UK
        bool is_active
        bool must_change_password
        json ui_preferences
        bigint created_by FK
    }
```

ملاحظة: `activity_log` وجداول spatie وجداول Laravel الافتراضية غير مرسومة (القسم 3.12 و3.13).

---

## 2. الاتفاقيات

### 2.1 ترميز الحروف والـ collation

| البند | القرار | السبب |
|---|---|---|
| ترميز قاعدة البيانات | `utf8mb4` | يدعم كل الحروف العربية دون فقدان. |
| الـ collation الافتراضي | `utf8mb4_0900_ai_ci` (افتراضي MySQL 8.4) | أسرع من `unicode_ci`. توحيد الهمزات والتاء المربوطة يتم في التطبيق على أعمدة `*_normalized`، فلا نعتمد على الـ collation لذلك. |
| أعمدة ASCII (`national_id`، `phone_*`، `row_hash`، `review_key`) | `CHARACTER SET ascii COLLATE ascii_bin` | مقارنة ثنائية دقيقة وفهرس أصغر (بايت واحد لكل حرف). |
| أعمدة `*_normalized` المستخدمة في UNIQUE | `utf8mb4_bin` | التفرّد على القيمة المطبّعة حرفياً، دون أن يدمج الـ collation قيمتين بصمت. |
| `search_name` (FULLTEXT) | `utf8mb4_0900_ai_ci` | FULLTEXT يحتاج collation غير ثنائي. |
| إعداد Laravel | `charset=utf8mb4`، `collation=utf8mb4_0900_ai_ci` صراحةً في `config/database.php` | نفس السلوك بالتطوير والسيرفر. |

### 2.2 المفاتيح الأساسية

| الفئة | النوع | الجداول |
|---|---|---|
| مرجعية صغيرة | `SMALLINT UNSIGNED` | `governorates`، `sectors`، `committees` |
| مرجعية متوسطة | `INT UNSIGNED` | `regions`، `org_tasks`، `lookup_aliases`، `document_sequences`، `settings` |
| بيانات كبيرة | `BIGINT UNSIGNED` | `persons`، `person_roles`، `case_studies`، `source_records`، `data_reviews`، `import_runs`، `users`، `activity_log` |

**السبب:** كل فهرس ثانوي في InnoDB يحمل نسخة من الـ PK، و`persons` فيها أربعة FK هرمية، فاستخدام `SMALLINT` للمحافظة والقاطع يوفّر مساحة فعلية. يجب أن يتطابق نوع عمود الـ FK تماماً (بما فيه `UNSIGNED`) مع PK المرجع.

### 2.3 التواريخ والطوابع الزمنية وحذف soft

| البند | القرار |
|---|---|
| `created_at` / `updated_at` | `TIMESTAMP NULL` على كل الجداول، ما عدا `activity_log` (حسب الحزمة). |
| المنطقة الزمنية | التخزين UTC، والعرض `APP_BUSINESS_TIMEZONE`. لذلك `APP_TIMEZONE=UTC` ويُضاف إعداد عرض `APP_BUSINESS_TIMEZONE` تستعمله `ArabicDate` وأدوات التنسيق. كل مفهوم «اليوم» و«السنة الحالية» و«هذا الشهر» (تاريخ الكتاب، سنة رقم الصادر، لوحة الأرقام، فترات التقارير) يُحسب بتوقيت العمل ثم يُحوَّل حدّا الفترة إلى UTC قبل الاستعلام على أعمدة `DATETIME`. |
| `deleted_at` (soft delete) | على `persons`، `case_studies`، `users` فقط. |
| بدون soft delete | الجداول المرجعية (تُعطَّل بـ `is_active`)، `person_roles`، `source_records`، `data_reviews`، `import_runs`، `document_sequences`، `settings`. |
| أوقات الأحداث (`disbursed_at`، `rejected_at`، `last_login_at`، `resolved_at`) | `DATETIME` (بدون تحويل ضمني، ويتجنّب حد 2038). |
| تاريخ الميلاد وتاريخ الكتاب | `DATE`؛ يُعرض الكتاب بصيغة `dd-mm-yyyy`. |

**السبب:** حذف شخص أو دراسة نهائياً يكسر سجل التدقيق ورقم الصادر. المستخدم لا يُحذف نهائياً لأن `created_by` و`causer_id` تشير إليه.

### 2.4 سلوك الـ FK عند الحذف (ON DELETE)

| العلاقة | السلوك | السبب |
|---|---|---|
| `sectors.governorate_id`، `regions.sector_id` | `RESTRICT` | لا يُحذف أب له أبناء. |
| `persons.governorate_id / sector_id / region_id / org_task_id` | `SET NULL` | حذف قيمة مرجعية (للأدمن، ومحجوب من التطبيق إذا كانت مستخدمة) لا يحذف الأشخاص. |
| `person_roles.person_id` | `CASCADE` | دور بلا شخص لا معنى له. |
| `person_roles.committee_id / org_task_id` | `SET NULL` | يبقى المسمى النصي محفوظاً. |
| `case_studies.person_id` | `RESTRICT` | ممنوع حذف نهائي لشخص عنده دراسات. |
| `case_studies.governorate_id`، `*_by` | `SET NULL` | |
| `case_studies.sender_committee_id` | `SET NULL` | يبقى `sender_name` محفوظاً. |
| `persons.created_by / updated_by`، `users.created_by` | `SET NULL` | |
| `source_records.import_run_id` | `CASCADE` | حذف تشغيلة يحذف صفوفها. |
| `source_records.person_id` | `SET NULL` | |
| `data_reviews.*` (import_run, person, source_record, resolved_by) | `SET NULL` | المراجعة تبقى كسجل. |
| `import_runs.started_by` | `SET NULL` | |
| `lookup_aliases.target_id` | بلا FK | الهدف متعدد الأنواع؛ التحقق في التطبيق (القسم 3.6). |

### 2.5 تخزين الـ Enums

كل enum يُخزَّن `VARCHAR(n)` بقيمة إنجليزية snake_case، ويُمثَّل بـ PHP backed enum من نوع `string` تحت `App\Enums`، مع cast في الـ Model، ودالة `label()` تعيد النص العربي.
**السبب:** `ENUM` الخاص بـ MySQL يحتاج `ALTER TABLE` لإضافة قيمة (ثقيل على `persons`)، و`TINYINT` يخفي المعنى. التحقق من القيم في FormRequest بقاعدة `Rule::enum()`، وليس بقيد `CHECK`.

### 2.6 المبالغ والعملات

- المبلغ `DECIMAL(12,2)` والعملة `VARCHAR(3)` بقيمة `USD` أو `ILS` (Enum `Currency`).
- المبلغ والعملة يُدخلان عند «تم الصرف» فقط (`ApproveCaseStudyRequest`)، فهما `NULL` للدراسة قيد الانتظار أو المرفوضة، ويُمسحان عند التراجع. لا مبلغ بلا عملة. كل مجموع يحسب الدراسات المصروفة فقط. قد تحمل دراسة قديمة قيد الانتظار أو مرفوضة مبلغاً سابقاً، فيظهر في القوائم والتصدير وتبويب الشخص والبطاقة ولا يدخل في أي مجموع. لا يُجمع مبلغان بعملتين: كل تجميع `GROUP BY currency`.
- ممنوع `FLOAT/DOUBLE` للمال.

### 2.7 التسمية

- الجداول `snake_case` بصيغة الجمع. الأعمدة إنجليزية `snake_case`. المنطقي `is_*` أو `in_*`.
- الـ FK: `<singular>_id`، أو اسم دور (`created_by`).
- الفهارس: `uq_<table>_<cols>` للفريد، `idx_<table>_<cols>` للعادي، `ft_<table>_<col>` للـ FULLTEXT، `fk_<table>_<col>` للمفتاح الأجنبي.
- الأعمدة المطبّعة تنتهي بـ `_normalized`.

### 2.8 المحرك

`InnoDB` للجميع (مطلوب لـ FULLTEXT مع FK وtransactions).

---

## 3. الجداول

اختصارات: **PK** مفتاح أساسي، **UQ** فريد، **FT** FULLTEXT. عمود «فارغ» يعني `NULL` مسموح.

### 3.1 الجداول المرجعية

تشترك الخمسة بنفس الأعمدة الأساسية. القيم تُنشأ عند استيراد الملف الأساسي (القسم 6.6)، وتُعدَّل من شاشة الأدمن. عند أي تعديل يُمسح كاش الخريطة (القسم 8).

#### 3.1.1 `governorates` (المحافظات)

الغرض: 5 محافظات (السهل، بيرسالم، الواحة، الجبل، الوادي). جذر الهرم.

| العمود | النوع | فارغ | افتراضي | الوصف |
|---|---|---|---|---|
| id | SMALLINT UNSIGNED AI (PK) | لا | | المعرّف |
| name | VARCHAR(100) | لا | | الاسم للعرض كما اعتُمد |
| name_normalized | VARCHAR(100) COLLATE utf8mb4_bin | لا | | `ArabicNormalizer::forSearch(name)` |
| is_active | TINYINT(1) | لا | 1 | معطّل لا يظهر بالقوائم الجديدة ويبقى بالبيانات القديمة |
| created_at / updated_at | TIMESTAMP | نعم | NULL | |

| الفهرس | الأعمدة | النوع | يخدم |
|---|---|---|---|
| PRIMARY | id | PK | الجلب بالمفتاح |
| uq_governorates_name | name_normalized | UNIQUE | منع التكرار وربط الاستيراد السريع (القسم 11.2 للخطة: UNIQUE `(parent_id, name_normalized)` حيث لا أب) |

#### 3.1.2 `sectors` (القواطع)

الغرض: القاطع التنظيمي داخل محافظة (≈18 قيمة). اسم القاطع قد يتكرر بين المحافظات، فالتعريف هو `(governorate_id, name_normalized)`.

| العمود | النوع | فارغ | افتراضي | الوصف |
|---|---|---|---|---|
| id | SMALLINT UNSIGNED AI (PK) | لا | | |
| governorate_id | SMALLINT UNSIGNED | لا | | FK → governorates |
| name | VARCHAR(100) | لا | | |
| name_normalized | VARCHAR(100) utf8mb4_bin | لا | | |
| is_active | TINYINT(1) | لا | 1 | |
| created_at / updated_at | TIMESTAMP | نعم | NULL | |

| الفهرس | الأعمدة | النوع | يخدم |
|---|---|---|---|
| uq_sectors_gov_name | (governorate_id, name_normalized) | UNIQUE | منع التكرار، وربط الاستيراد، وقائمة قواطع المحافظة (يغطي FK `governorate_id` كبادئة) |

FK: `fk_sectors_governorate` → `governorates(id)` ON DELETE RESTRICT.

#### 3.1.3 `regions` (المناطق)

الغرض: المنطقة داخل قاطع (≈98 قيمة). اسمها يتكرر بين القواطع، فالتعريف `(sector_id, name_normalized)`. المحافظة تُستنتج من القاطع ولا تُخزَّن هنا.

| العمود | النوع | فارغ | افتراضي | الوصف |
|---|---|---|---|---|
| id | INT UNSIGNED AI (PK) | لا | | |
| sector_id | SMALLINT UNSIGNED | لا | | FK → sectors |
| name | VARCHAR(150) | لا | | |
| name_normalized | VARCHAR(150) utf8mb4_bin | لا | | |
| is_active | TINYINT(1) | لا | 1 | |
| created_at / updated_at | TIMESTAMP | نعم | NULL | |

| الفهرس | الأعمدة | النوع | يخدم |
|---|---|---|---|
| uq_regions_sector_name | (sector_id, name_normalized) | UNIQUE | منع التكرار، وربط الاستيراد، وقائمة مناطق القاطع (يغطي FK `sector_id`) |

FK: `fk_regions_sector` → `sectors(id)` ON DELETE RESTRICT.

#### 3.1.4 `org_tasks` (المهام)

الغرض: المهام التنظيمية (618 كتابة، 612 بعد التوحيد). قائمة مسطحة بلا أب.

| العمود | النوع | فارغ | افتراضي | الوصف |
|---|---|---|---|---|
| id | INT UNSIGNED AI (PK) | لا | | |
| name | VARCHAR(190) | لا | | |
| name_normalized | VARCHAR(190) utf8mb4_bin | لا | | |
| is_active | TINYINT(1) | لا | 1 | |
| created_at / updated_at | TIMESTAMP | نعم | NULL | |

الفهرس: `uq_org_tasks_name` UNIQUE `(name_normalized)`: منع التكرار وربط الاستيراد وبحث قائمة المهام.

#### 3.1.5 `committees` (اللجان)

الغرض: لجان هيئة القيادة (19 لجنة بحسب عمود «اللجنة»). قائمة مسطحة. نفس أعمدة `org_tasks` مع `name VARCHAR(150)` و`id SMALLINT UNSIGNED`.

الفهرس: `uq_committees_name` UNIQUE `(name_normalized)`.

### 3.2 `lookup_aliases` (الكتابات البديلة)

الغرض: توحيد الكتابات المختلفة لقيمة مرجعية واحدة (مثل مراة/مرأة، أبوعين/أبو عين، «وسط» → «وسط بيرسالم» داخل محافظة بيرسالم فقط). تُستخدم عند الاستيراد فقط. **ألغى المالك شاشة إدارة الأسماء البديلة** (وكذلك «تطبيق الربط» وJob الطابور `low`): تبقى تعيينَ وقتِ استيراد، تُحمَّل من CSV محلي ومن هذا الجدول.

| العمود | النوع | فارغ | افتراضي | الوصف |
|---|---|---|---|---|
| id | INT UNSIGNED AI (PK) | لا | | |
| type | VARCHAR(20) | لا | | `governorate`، `sector`، `region`، `org_task`، `committee` |
| scope_id | INT UNSIGNED | لا | 0 | نطاق الاسم البديل: للقاطع = معرّف المحافظة، للمنطقة = معرّف القاطع، وغير ذلك 0 (عام). **ليس FK** لأن الجدول الأب يتغير بالنوع |
| alias | VARCHAR(190) | لا | | الكتابة البديلة كما أُدخلت |
| alias_normalized | VARCHAR(190) utf8mb4_bin | لا | | `forSearch(alias)` |
| target_id | INT UNSIGNED | لا | | معرّف القيمة المرجعية الهدف في جدول النوع |
| created_by | BIGINT UNSIGNED | نعم | NULL | FK → users |
| created_at / updated_at | TIMESTAMP | نعم | NULL | |

| الفهرس | الأعمدة | النوع | يخدم |
|---|---|---|---|
| uq_lookup_aliases_scope | (type, scope_id, alias_normalized) | UNIQUE | توحيد الكتابات: بحث `(type, scope, alias)` بالمطابقة التامة. **توسعة** للفهرس في الخطة `(type, alias_normalized)` بإضافة `scope_id` ليدعم الأسماء المقيّدة بنطاق (القسم 10) |
| idx_lookup_aliases_target | (type, target_id) | INDEX | عرض بدائل قيمة معينة بالشاشة، وحذف بدائل قيمة محذوفة |
| idx_lookup_aliases_created_by | created_by | INDEX | FK |

FK: `fk_lookup_aliases_created_by` → `users(id)` SET NULL.

ملاحظات:
- سلامة `target_id` (موجود، ومن نفس `type`، ومنسجم مع `scope_id`) يتحقق منها محمّل الاستيراد (`AliasEntryLoader`)؛ لا مسار إدخال من الأدمن بعد إلغاء الشاشة.
- التكرار بلا نطاق (`scope_id = 0`) مسموح إلى جانب نطاقي بنفس `alias_normalized`؛ ترتيب الحل في القسم 5.5.

### 3.3 `persons` (الأشخاص)

الغرض: السجل الموحد للأشخاص (≈97,916). الجدول الأكبر والأكثر استعلاماً.

| العمود | النوع | فارغ | افتراضي | الوصف |
|---|---|---|---|---|
| id | BIGINT UNSIGNED AI (PK) | لا | | |
| national_id | VARCHAR(12) ascii_bin | نعم | NULL | الهوية النظيفة (9 أرقام). NULL إذا مفقودة أو غير قابلة للاستخدام (صيغة غلط). UNIQUE |
| national_id_raw | VARCHAR(40) | نعم | NULL | القيمة الأصلية بعد التنظيف الأدنى، تُحفظ فقط عندما `id_status` ليس `valid` |
| id_status | VARCHAR(20) | لا | `missing` | `IdStatus` |
| full_name | VARCHAR(190) | لا | | الاسم للعرض (`forDisplay`) |
| search_name | VARCHAR(255) utf8mb4_0900_ai_ci | لا | | الاسم المطبّع (`forSearch`) |
| other_names | JSON | نعم | NULL | الكتابات الأخرى للاسم في الملفات المستوردة، للعرض (#385) |
| other_search_names | TEXT utf8mb4_0900_ai_ci | نعم | NULL | الكتابات نفسها مطبّعة ومفصولة بمسافة، للبحث (#385) |
| gender | VARCHAR(10) | نعم | NULL | `Gender` |
| birth_date | DATE | نعم | NULL | |
| marital_status | VARCHAR(10) | نعم | NULL | `MaritalStatus` |
| address | VARCHAR(255) | نعم | NULL | |
| phone_primary | CHAR(10) ascii_bin | نعم | NULL | `05XXXXXXXX` |
| phone_secondary | CHAR(10) ascii_bin | نعم | NULL | |
| account_type | VARCHAR(12) | لا | `staff` | `AccountType`: `staff` مستخدم اللوحة الرئيسية، `governorate` حساب محافظة يدخل بوابة المحافظة وحدها (#254) |
| governorate_account_key | SMALLINT UNSIGNED | نعم | مولَّد STORED | `IF(account_type = 'governorate', governorate_id, NULL)` بفهرس فريد: يمنع حسابين لمحافظة واحدة ولا يقيّد المستخدمين الآخرين. لهذا صار FK المحافظة `RESTRICT` (MySQL يمنع `SET NULL` على عمود تعتمد عليه عمود مولَّد) |
| governorate_id | SMALLINT UNSIGNED | نعم | NULL | FK |
| sector_id | SMALLINT UNSIGNED | نعم | NULL | FK |
| region_id | INT UNSIGNED | نعم | NULL | FK |
| org_task_id | INT UNSIGNED | نعم | NULL | FK: المهمة الأساسية |
| is_verified | TINYINT(1) | لا | 0 | «تم التحقق» من الملف الأساسي |
| is_leadership | TINYINT(1) | لا | 0 | عضو هيئة القيادة |
| in_allowance_list | TINYINT(1) | لا | 0 | ضمن كشف النثرية وأمناء السر |
| source | VARCHAR(10) | لا | `import` | `PersonSource` |
| created_by | BIGINT UNSIGNED | نعم | NULL | FK → users (NULL للاستيراد) |
| updated_by | BIGINT UNSIGNED | نعم | NULL | FK → users |
| created_at / updated_at | TIMESTAMP | نعم | NULL | |
| deleted_at | TIMESTAMP | نعم | NULL | soft delete |

الفهارس (كل فهارس القسم 11.2 للخطة موجودة، مع فهارس FK):

| الاسم | الأعمدة | النوع | الاستعلام الذي يخدمه |
|---|---|---|---|
| uq_persons_national_id | national_id | UNIQUE | البحث بالهوية، وupsert الاستيراد. قيم NULL المتعددة مسموحة |
| ft_persons_names | (search_name, other_search_names) | FULLTEXT | البحث بالاسم بأي ترتيب للكلمات، بالاسم المعتمد أو بأي كتابة أخرى في الملفات (#385): `MATCH` واحد على العمودين |
| idx_persons_structure | (governorate_id, sector_id, region_id) | INDEX | فلاتر الهيكل: محافظة، أو مع قاطع، أو مع منطقة. يغطي FK `governorate_id` |
| idx_persons_gov_name | (governorate_id, full_name, deleted_at) | INDEX | صفحة بعيدة لمحافظة مرتبة بالاسم (#48): يعيد الصفوف مرتبة فلا يفرز المحافظة كلها (قياس k6 على 100 ألف شخص: p95 للصفحات البعيدة 375ms قبل الفهرس) |
| idx_persons_sector | sector_id | INDEX | FK (وفلتر قاطع بلا محافظة، نادر) |
| idx_persons_region | region_id | INDEX | FK |
| idx_persons_org_task | org_task_id | INDEX | فلتر المهمة. يغطي FK |
| idx_persons_phone_primary | phone_primary | INDEX | البحث بالجوال الأساسي |
| idx_persons_phone_secondary | phone_secondary | INDEX | البحث بالجوال الثاني |
| idx_persons_is_leadership | is_leadership | INDEX | قائمة هيئة القيادة |
| idx_persons_in_allowance | in_allowance_list | INDEX | قائمة النثرية. قيم قليلة، الفهرس فعّال لقلة المطابقات |
| idx_persons_id_status | id_status | INDEX | قائمة الهويات التي تحتاج مراجعة (القيم غير `valid` قليلة) |
| idx_persons_full_name | full_name | INDEX | الترتيب بالاسم، والـ deferred join |
| idx_persons_created_by | created_by | INDEX | FK |
| idx_persons_updated_by | updated_by | INDEX | FK |
| idx_persons_is_deleted | ((deleted_at IS NOT NULL)) | INDEX وظيفي | تقارير الأشخاص (#44): العدد النشط = العدد الكلي من فهرس مغطٍّ ناقص المحذوفين soft، فلا يقرأ الاستعلام الجدول كله. وظيفي كي لا يدخل في خطط البحث (`deleted_at IS NULL`) |

ملاحظات:
- `national_id` UNIQUE يشمل الصفوف المحذوفة soft. الشخص المحذوف الذي أُعيد إدخاله بنفس الهوية **يُستعاد** (`restore`) ولا يُنشأ جديد (القسم 10).
- لا فهرس على `is_verified`، `gender`، `source` (انتقائية منخفضة). هذه الفلاتر الثلاثة **ثانوية فقط**: لا تُقبل وحدها، بل مع شرط مفهرس آخر (نص بحث، أو هيكل، أو مهمة، أو قائمة، أو حالة هوية، أو لجنة، أو «عنده دراسات»)، وإلا يُرفض الطلب 422 برسالة عربية، لأن عدّها وحدها مسح كامل (القسم 7.1، Q5f). يُضاف فهرس فقط إذا أثبت EXPLAIN الحاجة بعد قرار اللجنة (القسم 11، بند 20).
- كل قيمة `search_name` تُحسب في `Person::saving` (observer) من `full_name` عبر `ArabicNormalizer::forSearch()`؛ ممنوع كتابتها يدوياً.
- الكتابة بالجملة (`upsert` في 6.4) **لا تشغّل الـ observer**، لذا كل مسار جملة (الاستيراد، الـ seeder، `RecomputeSearchNamesJob`) يستدعي `ArabicNormalizer::forSearch(full_name)` صراحة عند بناء الصف. اختبار مطلوب: `search_name` لشخص مستورد يساوي `forSearch(full_name)`.
- **الكتابات الأخرى للاسم (#385):** `other_names` (JSON، قائمة بالصيغة الأصلية للعرض، حتى 10) و`other_search_names` (TEXT، المطبَّعة بـ `forSearch` مفصولة بمسافة، `utf8mb4_0900_ai_ci`)، كلاهما `NULL` لمن لا كتابة أخرى له. تُحسب من `source_records.raw_data`: كل مفتاح يحوي «الاسم»، الأسماء المختلفة بعد التطبيع عن `search_name`. تحسبها `PersonOtherNamesService` لدفعة أشخاص بلا استعلام داخل حلقة (قراءة الأشخاص وقراءة الصفوف وupsert واحد)، وتستدعيها كتابة الاستيراد بالجملة وPersonObserver عند تغيّر `full_name`، والأمر `persons:fill-other-names` للبيانات الموجودة. لا تُعدَّل `updated_at` ولا أي حقل آخر. كلمات البحث قد تُطابَق من العمودين معاً (كلمة من الاسم المعتمد وأخرى من كتابة ثانية)، وهو حدّ معروف لـ FULLTEXT متعدد الأعمدة.
- **`RecomputeSearchNamesJob`:** يعيد حساب `persons.search_name` بدفعات 1000 حسب `id` على طابور `low`. يُطلق **فقط** بأمر artisan `persons:recompute-search-names`، الذي يُشغَّل بعد أي تغيير في قواعد `ArabicNormalizer`. يرفع `data_version` مرة واحدة في النهاية، ولا يعتمد على القيم المرجعية ولا الأسماء البديلة.
- لا تُخزَّن `birth_date` و`gender` و`address` و`marital_status` من الملفات (غير موجودة بها، ما عدا الجنس من ملف القيادة). تُعبّأ يدوياً عند أول دراسة حالة.

FKs: `fk_persons_governorate`، `fk_persons_sector`، `fk_persons_region`، `fk_persons_org_task` (كلها SET NULL)، `fk_persons_created_by`، `fk_persons_updated_by` (SET NULL).

### 3.4 `person_roles` (الأدوار التنظيمية)

الغرض: كل مسمى/مهمة/لجنة لشخص من مصدر معين، بدل كتابتها فوق بعضها.

| العمود | النوع | فارغ | افتراضي | الوصف |
|---|---|---|---|---|
| id | BIGINT UNSIGNED AI (PK) | لا | | |
| person_id | BIGINT UNSIGNED | لا | | FK → persons |
| source | VARCHAR(12) | لا | | `RoleSource`: main، allowance، leadership، manual |
| title | VARCHAR(190) | لا | '' | المسمى/المهمة كما ورد (منظّف للعرض). فارغ مسموح لدور لجنة فقط |
| title_normalized | VARCHAR(190) utf8mb4_bin | لا | '' | `forSearch(title)` |
| org_task_id | INT UNSIGNED | نعم | NULL | FK: المهمة المرجعية إن طابقت |
| committee_id | SMALLINT UNSIGNED | نعم | NULL | FK: اللجنة |
| committee_key | SMALLINT UNSIGNED VIRTUAL GENERATED | لا | `IFNULL(committee_id,0)` | عمود مولّد لجعل UNIQUE يعمل مع NULL. VIRTUAL لا STORED، لأن MySQL يرفض (خطأ 1215) `ON DELETE SET NULL` على العمود الأساسي لعمود STORED مولّد |
| created_at / updated_at | TIMESTAMP | نعم | NULL | |

| الاسم | الأعمدة | النوع | يخدم |
|---|---|---|---|
| uq_person_roles_unique | (person_id, source, title_normalized, committee_key) | UNIQUE | منع تكرار الدور، وإعادة تشغيل الاستيراد، وعرض أدوار شخص (بادئة `person_id`). **توسعة** لفهرس الخطة `(person_id, source, title_normalized)` بإضافة اللجنة (القسم 10 و11) |
| idx_person_roles_committee | committee_id | INDEX | فلتر اللجنة (قائمة أعضاء لجنة) |
| idx_person_roles_org_task | org_task_id | INDEX | FK |
| idx_person_roles_source_title | (source, title_normalized, person_id) | INDEX | فلتر مهمة «عضو مجلس تنظيمي» وأمر تعبئتها: حاملو دور محدد من مصدر محدد |

FKs: `fk_person_roles_person` CASCADE، `fk_person_roles_committee` SET NULL، `fk_person_roles_org_task` SET NULL.

### 3.5 `import_runs` (تشغيلات الاستيراد)

الغرض: سجل كل تشغيلة فعلية لـ `persons:import` (التشغيل التجريبي `--dry-run` لا يكتب شيئاً، القسم 6.13).

| العمود | النوع | فارغ | افتراضي | الوصف |
|---|---|---|---|---|
| id | BIGINT UNSIGNED AI (PK) | لا | | |
| status | VARCHAR(12) | لا | `running` | `ImportRunStatus` |
| started_by | BIGINT UNSIGNED | نعم | NULL | FK → users (NULL عند التشغيل من CLI بلا مستخدم) |
| files | JSON | لا | | أسماء الملفات الثلاثة (basename فقط، بلا مسار كامل) وحجم كل منها |
| rows_read | INT UNSIGNED | لا | 0 | |
| rows_skipped_unchanged | INT UNSIGNED | لا | 0 | صفوف hash لم يتغير (إعادة تشغيل) |
| rows_rejected | INT UNSIGNED | لا | 0 | صفوف بلا اسم أو فارغة |
| persons_created | INT UNSIGNED | لا | 0 | |
| persons_merged | INT UNSIGNED | لا | 0 | صفوف انضمت لشخص موجود |
| duplicate_id_groups | INT UNSIGNED | لا | 0 | مجموعات هوية مكررة داخل نفس الملف |
| invalid_ids | INT UNSIGNED | لا | 0 | صفوف هويتها `invalid_checksum` أو `invalid_format` |
| missing_ids | INT UNSIGNED | لا | 0 | |
| phones_discarded | INT UNSIGNED | لا | 0 | جوالات غير صالحة صُفّرت |
| lookups_created | INT UNSIGNED | لا | 0 | |
| reviews_created | INT UNSIGNED | لا | 0 | |
| stats | JSON | نعم | NULL | تفصيل حسب النوع والمصدر والشيت |
| error_message | VARCHAR(500) | نعم | NULL | بدون بيانات شخصية |
| started_at | DATETIME | لا | | |
| finished_at | DATETIME | نعم | NULL | |
| created_at / updated_at | TIMESTAMP | نعم | NULL | |

الفهارس: `idx_import_runs_status` `(status, started_at)` (آخر تشغيلة/تشغيلة عالقة)، `idx_import_runs_started_by` `(started_by)` (FK).

### 3.6 `source_records` (سجل المصادر)

الغرض: أثر كل صف إكسيل: ما الذي قُرئ، وإلى أي شخص ذهب، وما نتيجته. أساس إعادة التشغيل الآمنة. **يحتوي بيانات شخصية خاماً** (`raw_data`)، لذلك يُعرض فقط بصلاحية `persons.view_sources`.

| العمود | النوع | فارغ | افتراضي | الوصف |
|---|---|---|---|---|
| id | BIGINT UNSIGNED AI (PK) | لا | | |
| import_run_id | BIGINT UNSIGNED | لا | | FK → import_runs (آخر تشغيلة لمست الصف) |
| source | VARCHAR(12) | لا | | main، allowance، leadership |
| source_file | VARCHAR(150) | لا | | اسم الملف (basename) |
| sheet_name | VARCHAR(100) | لا | | |
| row_number | INT UNSIGNED | لا | | رقم السطر في الإكسيل (يبدأ 1) |
| row_hash | CHAR(64) ascii_bin | لا | | SHA-256 لمحتوى الصف المطبّع (القسم 6.10) |
| raw_data | JSON | لا | | الأعمدة الأصلية: `{ "عنوان العمود": "قيمة" }`، وللأعمدة بلا عنوان `col_<index>` |
| outcome | VARCHAR(20) | لا | | `created`، `merged`، `unchanged`، `duplicate_not_merged`، `rejected` |
| person_id | BIGINT UNSIGNED | نعم | NULL | FK → persons |
| created_at | TIMESTAMP | نعم | NULL | |
| updated_at | TIMESTAMP | نعم | NULL | |

| الاسم | الأعمدة | النوع | يخدم |
|---|---|---|---|
| uq_source_records_position | (source, sheet_name, row_number) | UNIQUE | تحميل خريطة إعادة التشغيل، وupsert الصف نفسه |
| idx_source_records_row_hash | row_hash | INDEX | مطابقة صف انتقل مكانه (تغيّر ترتيب الملف) |
| idx_source_records_person | person_id | INDEX | تبويب «المصادر» بصفحة الشخص. FK |
| idx_source_records_run | import_run_id | INDEX | FK، وتقرير تشغيلة |

FKs: `fk_source_records_run` CASCADE، `fk_source_records_person` SET NULL.

### 3.7 `data_reviews` (مراجعة البيانات)

الغرض: قائمة العمل اليدوية لكل تعارض أو قيمة مشكوك فيها، مع القيمتين والمصدرين.

| العمود | النوع | فارغ | افتراضي | الوصف |
|---|---|---|---|---|
| id | BIGINT UNSIGNED AI (PK) | لا | | |
| type | VARCHAR(30) | لا | | `DataReviewType` |
| status | VARCHAR(12) | لا | `open` | `DataReviewStatus` |
| person_id | BIGINT UNSIGNED | نعم | NULL | FK: الشخص المعني (NULL لصف بلا هوية لم يُطابَق) |
| field | VARCHAR(40) | نعم | NULL | اسم الحقل (`full_name`، `governorate`، `phone_primary`...) |
| existing_value | VARCHAR(500) | نعم | NULL | القيمة المحفوظة بالنظام |
| incoming_value | VARCHAR(500) | نعم | NULL | القيمة الواردة |
| existing_source | VARCHAR(12) | نعم | NULL | `RoleSource` (مصدر القيمة الحالية) |
| incoming_source | VARCHAR(12) | نعم | NULL | مصدر القيمة الواردة |
| import_run_id | BIGINT UNSIGNED | نعم | NULL | FK |
| source_record_id | BIGINT UNSIGNED | نعم | NULL | FK: صف المصدر الوارد |
| review_key | CHAR(40) ascii_bin | لا | | `sha1(type|person_id_or_0|source|sheet|row_number|field|incoming_value)` (الشخص NULL يُحسب 0، وموضع المصدر هو source+sheet+row_number)، يمنع تكرار نفس المراجعة عند إعادة التشغيل (القسم 6.11) |
| resolution | VARCHAR(20) | نعم | NULL | `keep_existing`، `use_incoming`، `manual_edit`، `dismissed` |
| resolution_note | VARCHAR(500) | نعم | NULL | |
| resolved_by | BIGINT UNSIGNED | نعم | NULL | FK → users |
| resolved_at | DATETIME | نعم | NULL | |
| created_at / updated_at | TIMESTAMP | نعم | NULL | |

| الاسم | الأعمدة | النوع | يخدم |
|---|---|---|---|
| uq_data_reviews_key | review_key | UNIQUE | upsert idempotent. مراجعة محلولة لا تُعاد فتحها لأن مفتاحها موجود |
| idx_data_reviews_status_type | (status, type) | INDEX | قائمة المراجعة (فلتر الحالة والنوع) |
| idx_data_reviews_person | person_id | INDEX | مراجعات شخص. FK |
| idx_data_reviews_run | import_run_id | INDEX | FK |
| idx_data_reviews_source_record | source_record_id | INDEX | FK |
| idx_data_reviews_resolved_by | resolved_by | INDEX | FK |

### 3.7a `person_import_exclusions` (ما أزاله مستخدم يدوياً، #198)

الغرض: لا يعيد `persons:import` علامة «هيئة القيادة» أو «كشف النثرية» مسحها مستخدم، ولا دوراً مستورَداً حذفه مستخدم. يُسجَّل المسح في معاملة التعديل نفسها (`PersonService::update` و`PersonRoleService::remove`)، وتشغيل الاستيراد يتخطاه ويفتح مراجعة من النوع `manual_edit_kept`. إعادة تفعيل العلامة يدوياً تمسح السجل. الإضافة فقط (جدول جديد).

| العمود | النوع | الوصف |
|---|---|---|
| person_id | BIGINT UNSIGNED | FK إلى `persons`، `CASCADE` |
| kind | VARCHAR(12) | `ImportExclusionKind`: `leadership` أو `allowance` أو `role` |
| source | VARCHAR(12) | مصدر الدور (فارغ للعلامة) |
| title_normalized | VARCHAR(190) bin | عنوان الدور المطبَّع (فارغ للعلامة) |
| committee_key | SMALLINT UNSIGNED | رقم اللجنة، 0 بلا لجنة |

الفهرس: `uq_person_import_exclusions` UNIQUE على (person_id, kind, source, title_normalized, committee_key).

خارج نطاق #198: علامة «موثّق» (`is_verified`) لا تُحفَظ هنا، فإعادة الاستيراد قد تعيد تفعيلها بعد أن مسحها مستخدم.

### 3.8 `case_studies` (دراسات الحالة)

الغرض: كتاب دراسة الحالة وحالته (انتظار، صرف، رفض). لا تُحفظ ملفات PDF؛ الكتاب يُعاد توليده من هذا السجل ومن `person_snapshot`.

| العمود | النوع | فارغ | افتراضي | الوصف |
|---|---|---|---|---|
| id | BIGINT UNSIGNED AI (PK) | لا | | |
| person_id | BIGINT UNSIGNED | لا | | FK → persons. يتغيّر عبر «استبدال الاسم» وحده (FR-CS-12)، ومعه `person_snapshot` و`task_title`، و`governorate_id` لدراسة قيد الانتظار |
| outgoing_number | INT UNSIGNED | لا | | رقم الصادر (تسلسلي سنوي). يُعرض دائماً بالشكل `رقم/سنة` (مثل `15/2026`) في الواجهة والكتاب والتصدير |
| outgoing_year | SMALLINT UNSIGNED | لا | | سنة الصادر (ميلادية) = سنة `letter_date` بتوقيت العمل |
| letter_date | DATE | لا | | تاريخ الكتاب = تاريخ إنشاء الدراسة بتوقيت العمل، ولا يُعدَّل يدوياً (افتراض 25 في SRS) |
| person_snapshot | JSON | لا | | بيانات الشخص كما انطبعت (القسم 9.5) |
| governorate_id | SMALLINT UNSIGNED | نعم | NULL | FK: للتقارير (محافظة الشخص وقت الإنشاء) |
| task_title | VARCHAR(255) | نعم | NULL | «المهمة» المطبوعة (معبّأة من الأدوار وقابلة للتعديل) |
| sender_type | VARCHAR(20) | نعم | NULL | `CaseStudySenderType`: `committee` (لجنة) أو `other` (أخرى). الدراسات القديمة NULL |
| sender_committee_id | SMALLINT UNSIGNED | نعم | NULL | FK → committees (مع `sender_type = committee`) |
| sender_name | VARCHAR(150) | نعم | NULL | «الجهة المرسلة» في صفحة الدراسة والقائمة والتصدير (لا تُطبع في الكتاب): نسخة لحظة الحفظ من اسم اللجنة أو الاسم المكتوب، فلا تتأثر بإعادة تسمية اللجنة |
| sender_governorate_id | SMALLINT UNSIGNED | نعم | NULL | FK → governorates (`RESTRICT`)، فهرس (`sender_governorate_id`, `status`): المحافظة التي أرسلت كتاب الدراسة (#211)، وتُعدّ دراساتها في لوحة المحافظة (#281)؛ مع `sender_type = other` و`sender_name` = اسم المحافظة وقت الإرسال |
| family_size | SMALLINT UNSIGNED | نعم | NULL | عدد أفراد الأسرة (1..99): إلزامي في نموذج الإنشاء والتعديل، وفارغ لدراسة جاءت من الاستيراد |
| housing_type | VARCHAR(20) | نعم | NULL | `HousingType`: فارغ لدراسة مستوردة |
| housing_condition | VARCHAR(255) | نعم | NULL | وصف حالة السكن |
| rent_amount | DECIMAL(12,2) | نعم | NULL | مطلوب إذا `housing_type = rented` |
| rent_currency | VARCHAR(3) | نعم | NULL | `Currency` |
| case_description | TEXT | نعم | NULL | وصف الحالة: فارغ لدراسة مستوردة، والكتاب يأخذ جملة ثابتة |
| amount | DECIMAL(12,2) | نعم | NULL | المبلغ المصروف: يُدخل عند «تم الصرف» ويُمسح عند التراجع. لا يُطبع في كتاب هذه الدراسة، ويُطبع مع عملته في جدول «الكتب السابقة» لكتب الشخص اللاحقة (القسم 9.5) |
| currency | VARCHAR(3) | نعم | NULL | `Currency`، مع المبلغ |
| proposed_amount | DECIMAL(12,2) | نعم | NULL | المبلغ الذي اقترحته المحافظة لهذا الطلب في كتابها (#373). يُكتب مرة عند الإرسال ولا يُعدَّل، ولا يدخل أي تقرير أو موازنة (المصروف يُحسب من `amount` وحده) |
| proposed_currency | VARCHAR(3) | نعم | NULL | `Currency`، مع المبلغ المقترح. الدراسات القديمة وغير القادمة من كتاب محافظة NULL |
| status | VARCHAR(12) | لا | `pending` | `CaseStudyStatus` |
| disbursed_at | DATETIME | نعم | NULL | من «تاريخ الصرف» المختار عند الاعتماد: اللحظة نفسها لليوم، وظهر اليوم بتوقيت العمل لغيره |
| disbursed_by | BIGINT UNSIGNED | نعم | NULL | FK → users |
| rejected_at | DATETIME | نعم | NULL | |
| rejected_by | BIGINT UNSIGNED | نعم | NULL | FK → users |
| rejection_reason | VARCHAR(500) | نعم | NULL | إجباري عند الرفض، ويُصفَّر مع `rejected_*` عند التراجع |
| created_by | BIGINT UNSIGNED | نعم | NULL | FK → users |
| updated_by | BIGINT UNSIGNED | نعم | NULL | FK → users |
| created_at / updated_at | TIMESTAMP | نعم | NULL | `created_at` هو «تاريخ الدراسة» الذي اختاره المستخدم (ظهر اليوم بتوقيت العمل إن لم يكن اليوم)، ويطابقه `letter_date` و`outgoing_year`؛ و`updated_at` بالوقت الفعلي |
| deleted_at | TIMESTAMP | نعم | NULL | soft delete |

| الاسم | الأعمدة | النوع | يخدم |
|---|---|---|---|
| uq_case_studies_outgoing | (outgoing_number, outgoing_year) | UNIQUE | البحث برقم الصادر بواجهة الاعتماد (يعمل أيضاً بالرقم وحده كبادئة) |
| idx_case_studies_outgoing_year_number | (outgoing_year, outgoing_number) | INDEX | أعلى رقم صادر في سنة (`max(outgoing_number)`) لرقم الصادر التالي دون مسح المفتاح الفريد |
| idx_case_studies_sender_committee | sender_committee_id | INDEX | فلتر «الجهة المرسلة» بلجنة محددة. يغطي FK |
| idx_case_studies_sender_type | sender_type | INDEX | فلتر «الجهة المرسلة» بـ«أخرى» |
| idx_case_studies_person_status | (person_id, status) | INDEX | تنبيه التكرار وجدول الكتب السابقة. يغطي FK `person_id` |
| idx_case_studies_status_created | (status, created_at) | INDEX | قائمة «قيد الانتظار» مرتبة بالأقدم أولاً (FR-APR-06) |
| idx_case_studies_gov_status_date | (governorate_id, status, letter_date) | INDEX | التقارير حسب المحافظة والحالة والفترة. يغطي FK `governorate_id` |
| idx_case_studies_disbursed_at | disbursed_at | INDEX | تقارير الصرف حسب الفترة، «المصروف هذا الشهر» |
| idx_case_studies_rejected_at | rejected_at | INDEX | «المرفوض هذا الشهر» في اللوحة (SRS FR-RPT-01). **إضافة** لفهارس الخطة |
| idx_case_studies_letter_date | letter_date | INDEX | قائمة الدراسات وتقرير الدراسات بالفترة وحدها (بلا محافظة ولا حالة)، والترتيب الافتراضي بالأحدث. **إضافة** لفهارس الخطة: الفهرس الثلاثي لا يخدمها لأن `letter_date` ثالث أعمدته |
| idx_case_studies_created_by | (created_by, created_at) | INDEX | فلتر «المُنشئ» بقائمة الدراسات. يغطي FK |
| idx_case_studies_import | import_id | INDEX | فلتر «دفعة الاستيراد» بالقائمة (Q10g). يغطي FK `import_id` |
| idx_case_studies_sender_governorate_created | (sender_governorate_id, created_at, status) | INDEX | أرقام «عند اللجنة» برئيسية بوابة المحافظة: تجميع دراسات الشهر حسب الحالة والعملة بفهرس يغطي الفلتر والحالة (#281). **إضافة** |
| idx_case_studies_updated_by | updated_by | INDEX | FK |
| idx_case_studies_disbursed_by | disbursed_by | INDEX | FK |
| idx_case_studies_rejected_by | rejected_by | INDEX | FK |

FKs: `fk_case_studies_person` RESTRICT؛ `fk_case_studies_import` RESTRICT؛ البقية SET NULL.

`import_id` (BIGINT UNSIGNED، فارغ): دفعة الاستيراد التي أنشأت الدراسة، وفارغ للدراسات اليدوية (#253).

### 3.8a `case_study_imports` (دفعات استيراد دراسات الحالة، #253)

الغرض: سجل خفيف لكل استيراد من Excel يربط دراساته. لا يُحفظ الملف ولا أي قيمة منه.

| العمود | النوع | فارغ | الوصف |
|---|---|---|---|
| id | BIGINT UNSIGNED AI (PK) | لا | |
| user_id | BIGINT UNSIGNED | نعم | FK → users، `SET NULL` |
| file_sha256 | CHAR(64) | لا | بصمة الملف؛ وعند إعادة استيراد الملف نفسه بصمة مشتقة فريدة (البصمة الأصلية في سجل التدقيق) |
| rows_count | INT UNSIGNED | لا | عدد الدراسات |
| created_at | TIMESTAMP | نعم | وقت الاستيراد |

الفهارس: `uq_case_study_imports_file_sha256` UNIQUE (معرفة أن الملف مُستورد من قبل لاشتقاق بصمة جديدة، ولا يمنع الاستيراد، Q10j)، `idx_case_study_imports_user` (user_id، Q10k، ويغطي FK `fk_case_study_imports_user`).

قيود التطبيق (CaseStudyService، وليست قيود DB):
- `rent_amount` و`rent_currency` معاً أو لا شيء، وإلزاميان فقط عند `rented`.
- `status = disbursed` يتطلب `disbursed_at/by`؛ `rejected` يتطلب `rejected_at/by/rejection_reason`.
- التعديل مسموح عندما `status` = `pending` أو `disbursed` (`CaseStudyStatus::isEditable()`)، ولا تُعدَّل المرفوضة (SRS FR-CS-09 وFR-CS-11). تعديل `amount` و`currency` و`budget_fund_id` و`budget_governorate_id` و`disbursed_at` لدراسة مصروفة يحتاج صلاحيتي الصرف والتراجع، تحت قفل الصف وبمطابقة بصمة المال؛ و`disbursed_by` لا يتغير، و`budget_governorate_id` المساوي لـ `governorate_id` يُخزَّن NULL.
- الحذف (soft) مسموح في أي حالة بصلاحية `case_studies.delete`، ولـ `disbursed` مع `disbursements.revert` أيضاً (SRS FR-CS-10). حذف دراسة مصروفة يحذف نهائياً مراسلتها (وصفوف `correspondence_case_studies` بالـ cascade) في المعاملة نفسها، ويخرج مبلغها من صرف شهر `disbursed_at` لأن استعلامات الصرف تستثني `deleted_at`؛ لا تغيير في المخطط. رقم الصادر المحذوف لا يُعاد استخدامه: `uq_case_studies_outgoing` يشمل الصفوف المحذوفة، و`last_number` لا ينقص أبداً.
- `housing_type` و`case_description` و`family_size` إلزامية في النموذج (يفرضها `StoreCaseStudyRequest` ونموذج التعديل) وقابلة للفراغ في القاعدة لأن الاستيراد لا يحملها. المبلغ والعملة لا يُطلبان عند الإنشاء.
- انتقالات الحالة المسموحة: القسم 4.6.

### 3.9 `document_sequences` (تسلسل أرقام الصادر)

الغرض: توليد رقم الصادر دون تكرار حتى مع الحفظ المتزامن.

| العمود | النوع | فارغ | افتراضي | الوصف |
|---|---|---|---|---|
| id | INT UNSIGNED AI (PK) | لا | | |
| name | VARCHAR(40) | لا | | `case_study_outgoing` |
| year | SMALLINT UNSIGNED | لا | | السنة |
| last_number | INT UNSIGNED | لا | 0 | آخر رقم صدر |
| created_at / updated_at | TIMESTAMP | نعم | NULL | |

الفهرس: `uq_document_sequences_name_year` UNIQUE `(name, year)`.

خوارزمية `OutgoingNumberService::next()` داخل **نفس transaction** حفظ الدراسة:
1. `INSERT IGNORE (name, year, last_number=0)` (ينشئ سنة جديدة). السنة = سنة `letter_date` بتوقيت العمل.
2. `SELECT id, last_number FROM document_sequences WHERE name=? AND year=? FOR UPDATE`.
3. `UPDATE ... SET last_number = last_number + 1` وإرجاع القيمة.
4. إدخال الدراسة بالرقم. عند الفشل يتراجع كل شيء فلا تنشأ فجوات.

يُنفَّذ هذا **في آخر خطوة ممكنة** داخل transaction الحفظ (بعد التحقق وبناء اللقطة) لتقصير زمن القفل. «Short transaction» في الخطة تعني هذا الـ transaction وليس transaction منفصلاً. الأرقام المحذوفة (soft) لا تُعاد.

شاشة الإعدادات «رقم الصادر التالي»: يُدخل الأدمن الرقم N الذي يريده للدراسة القادمة. يُقبل إذا N > `last_number` وN أكبر من أكبر `outgoing_number` مستخدم لتلك السنة (بما فيه المحذوف soft)، ويُخزَّن `last_number = N - 1` تحت نفس القفل (`FOR UPDATE`) وبسجل تدقيق. للسنة الحالية فقط، وتُنشأ صفّها إن لم يوجد. لا يمكن إنقاص التسلسل أبداً.

### 3.10 `settings` (الإعدادات)

الغرض: إعدادات الكتاب والنظام، مفتاح/قيمة، مكاشة للأبد وتُمسح عند التعديل.

| العمود | النوع | فارغ | افتراضي | الوصف |
|---|---|---|---|---|
| id | INT UNSIGNED AI (PK) | لا | | |
| key | VARCHAR(100) ascii_bin | لا | | مفتاح منقّط |
| value | LONGTEXT | نعم | NULL | JSON مرمّز، أو data URI لصورة الترويسة |
| updated_by | BIGINT UNSIGNED | نعم | NULL | FK → users |
| created_at / updated_at | TIMESTAMP | نعم | NULL | |

الفهارس: `uq_settings_key` UNIQUE `(key)`، `idx_settings_updated_by` `(updated_by)` (FK، SET NULL).

المفاتيح المعتمدة: `letter.signatory_name`، `letter.recipient_name`، `letter.recipient_title` (الأخيران للمراسلة فقط، #247)، `letter.header_mode` (`blank` | `image`)، `letter.header_image` (data URI، حد أقصى 1MB، محفوظ في القاعدة وليس على القرص)، `letter.paper_size` (`A4` | `A5`، الافتراضي `A4`)، `export.max_pdf_rows` (عدد صحيح، الافتراضي 1000، المدى 100-5000).

قواعد الصورة والكاش:
- التحقق من `letter.header_image` بفحص حقيقي لبايتات الصورة بعد فك الـ data URI (PNG أو JPG فقط، لا SVG)، وبحجم مفكوك ≤ 1MB، لا بالاعتماد على الامتداد أو نوع MIME المُرسَل.
- مفتاح الكاش `settings:all` **يستثني** `letter.header_image` حتى لا تُحمَّل صورة بالميغابايت مع كل طلب. للصورة مفتاح كاش منفصل يُقرأ عند توليد PDF فقط ويُمسح عند التعديل.
- ترويسة الكتاب (`header_mode`/`header_image`) و`paper_size` تُطبَّق وقت الطباعة (من الإعدادات الحالية)، وكذلك الموقِّع: كلها تُقرأ دائماً من الإعدادات الحالية ولا تُنسخ إلى الدراسة. قرار صاحب المنتج بتاريخ 2026-11-26 (افتراض 26 في SRS). حُذفت الأعمدة `recipient_name` و`recipient_title` و`signatory_name` من `case_studies`. وحُذف المرسل إليه من كتاب الدراسة (قرار صاحب المنتج بتاريخ 2026-12-07، #202) ثم أُعيد في المراسلة فقط (#247) بالمفتاحين `letter.recipient_*` نفسيهما.

### 3.10.1 `correspondences` و`correspondence_case_studies` (المراسلات، #247)
`correspondences`: `kind` (`individual` | `group`)، `outgoing_number` و`outgoing_year` (فريد معاً، من تسلسل `document_sequences` نفسه)، `letter_date`، `governorate_id` (قد يكون NULL في الفردية)، `currency`، `total_amount` DECIMAL(14,2)، `studies_count`، `reason` (للفردية فقط: سبب الكتاب المجمَّد عند الإنشاء من وصف حالة الدراسة عبر `LetterReason`، فلا تغيّره إعادة الطباعة؛ والمراسلات الأقدم تحمل ما كُتب وقتها؛ ويُعاد كتابته عند تغيير وصف دراسة مصروفة وكان السبب هو المشتق من الوصف القديم، أو من صفحة المراسلة (FR-LTR-12) دون تغيير `updated_at`؛ `''` سبب أفرغه المستخدم ويُطبع أسطراً منقّطة، وNULL للجماعية)، لقطة الأطراف `recipient_name` و`recipient_title` و`signatory_name` و`signatory_title`، وعمودا `second_signatory_name` و`second_signatory_title` لم يعودا مستعملين (أُلغي الموقّع الثاني في 2026-12-16)، `created_by`، والطوابع. فهارس: `uq_correspondences_outgoing`، المحافظة، المنشئ.

`correspondence_case_studies`: `correspondence_id` (cascade) و`case_study_id` (restrict) و`amount` و`currency` لقطة وقت الإنشاء، تتحدّث مع `total_amount` عند تعديل دراسة مصروفة لمراسلتها الحالية وحدها (SRS FR-LTR-11)، دون رقم الصادر أو التاريخ أو الأطراف؛ وتُختم `correspondences.updated_at` إن صار تاريخ صرفها بعد `created_at`. فريد على الزوج `uq_correspondence_case_studies_pair`، وفهرس `idx_correspondence_case_studies_study` لإيجاد المراسلات السابقة لدراسة. و`task` (الصفة): تأخذها المراسلة الجديدة من صفة الدراسة وإلا من سجل الشخص؛ NULL لم تُضبط قط (تُعرض في صفحة المراسلة بقيمة السجل وتُخزَّن مع أول حفظ)، و`''` أفرغها المستخدم عمداً، وكلتاهما تُطبع خانة فارغة. و`national_id` (`''` إن لم يُعرف) و`phone` يملؤهما حفظ صفحة المراسلة عندما يصيران معروفين. لا عمود صفة في `correspondence_external_cases`.

إعادة الطباعة تقرأ من هذه الجداول سطر المراسلة المخزَّن (ومحافظة الدراسة في المراسلة المختلطة)، لا بيانات الشخص أو الدراسة الحالية.

`correspondence_external_cases` (إضافة صرفة قابلة للتراجع، مراسلة الحالات الإنسانية): `correspondence_id` (FK cascade → correspondences) و`external_case_id` (FK restrict → external_cases) و`amount` DECIMAL(12,2) و`currency` و`full_name` و`national_id` و`phone` و`gender` لقطة وقت الإنشاء (فيعتمد الـ PDF عليها وحدها)، ولا عمود `task`. فريد على الزوج `uq_correspondence_external_cases_pair`، وفهرس `idx_correspondence_external_cases_case(external_case_id)` لإيجاد المراسلة الحالية للحالة ولقراءة قفل المراسلة الواحدة. المراسلات هنا فردية فقط، من تسلسل الأرقام نفسه، و`correspondences.studies_count` = 1 للحالة الإنسانية أيضاً. `CorrespondenceRepository::lines()` يقرأ جدول الدراسات أولاً ولا يقرأ هذا الجدول إلا إن لم يجد سطراً، فلا يتأثر كود الدراسات إن لم يكن الجدول قد أُنشئ بعد؛ وشاشات الحالات الإنسانية تتحقق من وجوده (`externalLettersAvailable`) وتعطّل الأيقونة بسبب «لم تُفعَّل بعد». تراجع الهجرة: `dropIfExists`.
 مفاتيح الإعدادات المضافة: `letter.recipient_name` و`letter.recipient_title` (أُعيد استعمالهما، ولا يُطبعان في كتاب الدراسة).

### 3.11 `users` (إضافات على جدول Laravel)

الغرض: المستخدمون الداخليون. يُنشئهم السوبر أدمن فقط، دون تسجيل عام. الأعمدة القياسية من Laravel/Fortify (`id`، `name`، `password`، `remember_token`، timestamps) تبقى. أعمدة التحقق الثنائي الأربعة (`two_factor_exempt` و`two_factor_secret` و`two_factor_recovery_codes` و`two_factor_confirmed_at`) أُسقطت بالترحيل `2026_12_24_100004_drop_two_factor_columns_from_users` بعد إلغاء الميزة (#380). التعديلات:

| العمود | النوع | فارغ | افتراضي | الوصف |
|---|---|---|---|---|
| username | VARCHAR(50) ascii_bin | لا | | اسم الدخول (حروف لاتينية وأرقام و`._-`) UNIQUE |
| email | VARCHAR(190) | نعم | NULL | **يصبح اختيارياً** (لا استرجاع بالإيميل) |
| is_active | TINYINT(1) | لا | 1 | المعطّل لا يستطيع الدخول |
| must_change_password | TINYINT(1) | لا | 0 | 1 عند إنشاء المستخدم أو إعادة تعيين كلمة مروره من الأدمن، ويُصفَّر عند تغييرها بنفسه. السوبر أدمن المُنشأ بـ artisan لا يُجبَر |
| temporary_password_set_at | TIMESTAMP | نعم | NULL | لحظة وضع الأدمن كلمة المرور المؤقتة (إنشاء الحساب أو إعادة التعيين)؛ يرفضها الدخول بعد `auth.temporary_password_hours` (72 ساعة افتراضياً). يُصفَّر عند تغيير المستخدم لها. الحسابات التي تنتظر التغيير وقت الترحيل بدأت مدتها منه (#269) |
| ui_preferences | JSON | نعم | NULL | تفضيلات الواجهة (مفاتيح الأعمدة المعروضة من قائمة مسموحة). لا تُدقَّق ولا ترفع `data_version` |
| last_login_at | DATETIME | نعم | NULL | |
| governorate_id | SMALLINT UNSIGNED | نعم | NULL | FK → governorates (`SET NULL`). المحافظة التي يعمل لها المستخدم، وتحدّد ما يراه في قسم الحالات الإنسانية |
| created_by | BIGINT UNSIGNED | نعم | NULL | FK → users |
| deleted_at | TIMESTAMP | نعم | NULL | soft delete |

| الاسم | الأعمدة | النوع | يخدم |
|---|---|---|---|
| uq_users_username | username | UNIQUE | تسجيل الدخول باسم المستخدم |
| uq_users_email | email | UNIQUE | يُبقى (قيم NULL متعددة مسموحة) |
| idx_users_created_by | created_by | INDEX | FK |
| idx_users_governorate | governorate_id | INDEX | FK |
| uq_users_governorate_account | governorate_account_key | UNIQUE | حساب واحد لكل محافظة، وقراءة حسابات المحافظات |

لا عمود `email_verified_at` (يُحذف من الـ migration)، ولا جدول `password_reset_tokens`.

### 3.12 جداول spatie

| الجدول | الاستخدام |
|---|---|
| `permissions`، `roles`، `model_has_permissions`، `model_has_roles`، `role_has_permissions` | **مستخدمة** (`spatie/laravel-permission`) بإعداد `teams = false`. مفاتيح الصلاحيات من الكتالوج في الخطة (القسم 9). الكاش يعمل على Redis ويُمسح عند تعديل الأدمن. الأدوار الجاهزة ستة: `system_manager` و`data_entry` و`social_researcher` و`disbursement_approver` و`reports_viewer` و`governorate_staff` (موظف محافظة، يُنشأ بـ migration على قاعدة قائمة ولا يُعاد ضبط دور موجود؛ ويُلزَم حامله بـ `users.governorate_id`) |
| `activity_log` | **مستخدم** (`spatie/laravel-activitylog`) بالفهارس: `(subject_type, subject_id)`، `causer_id`، `created_at`. الخطة تطلبها بالتحديد، وتُضاف في migration مستقل مع فهرس `(log_name, created_at)` لشاشة التدقيق |

### 3.13 جداول Laravel الافتراضية

| الجدول | القرار | السبب |
|---|---|---|
| `sessions` | **غير مستخدم** | `SESSION_DRIVER=redis` (قاعدة Redis مستقلة). الجلسات تنتهي بالـ TTL، فلا مهمة مجدولة لتنظيفها |
| `cache`، `cache_locks` | **غير مستخدمة** | `CACHE_STORE=redis`، والأقفال Redis |
| `jobs` | **غير مستخدم** | `QUEUE_CONNECTION=redis` + Horizon |
| `job_batches` | **مستخدم** | دفعات Job Batch (استيراد من الواجهة مستقبلاً، وربط الأسماء البديلة بنسبة تقدم) تحتفظ بحالتها في قاعدة البيانات |
| `failed_jobs` | **مستخدم** (`QUEUE_FAILED_DRIVER=database-uuids`) | حفظ الفاشل بشكل دائم يظهر بـ Horizon ويقاوم مسح Redis |
| `password_reset_tokens` | **غير مستخدم** | لا استرجاع كلمة سر بالإيميل |
| `migrations` | مستخدم | |
| جداول Pulse (`pulse_*`) | مستخدمة (حزمة Pulse) | مراقبة داخلية، مع `PULSE_INGEST_DRIVER=redis` لتخفيف الكتابة |
| Telescope | تطوير فقط | |

الجداول غير المستخدمة تُحذف من الـ migrations المولّدة من الـ starter kit لتجنّب جداول فارغة.

**المهام المجدولة (حاوية `scheduler`):** النسخ الاحتياطي المشفّر، و`queue:prune-failed` لتقليم `failed_jobs`. لا مهمة لتنظيف الجلسات لأنها في Redis وتنتهي بالـ TTL.

### 3.14 الحالات الإنسانية، لأشخاص من خارج الهيكل (`external_persons` و`external_cases` و`external_case_batches`)

الغرض: دراسات حالة اجتماعية لأشخاص ليسوا في الهيكل التنظيمي. **جداول منفصلة كلياً** عن `persons` و`case_studies`: لا مفتاح أجنبي ولا علاقة ولا استعلام يربطها بهما. الرابط الوحيد هو فحص الهوية في أول خطوة من فورم الإضافة، وهو يقف برسالة بدون أي بيانات عن الشخص إذا كانت الهوية في الهيكل. ومن لا يملك `external_cases.all_governorates` لا يصل إلا إلى محافظته (`users.governorate_id`)، ومن لا محافظة له لا يرى شيئاً.

**`external_persons`:**

| المجموعة | الأعمدة |
|---|---|
| الهوية | `national_id` (فريد، بنفس تطبيع الهوية)، `id_status` |
| الاسم | `full_name`، `search_name` (للبحث بنفس قواعد الهيكل) |
| البيانات الشخصية | `gender`، `birth_date`، `marital_status`، `phone` |
| العنوان | `governorate_id` (إجباري)، `address` |
| النظام | `created_by`، `updated_by`، timestamps، soft deletes |

الفهارس: `uq_external_persons_national_id` (UNIQUE)، FULLTEXT على `search_name`، وفهرس لكل مفتاح أجنبي.

**`external_cases`:**

| المجموعة | الأعمدة |
|---|---|
| الشخص والمحافظة | `external_person_id`، `governorate_id` (نسخة للتصفية) |
| الكتاب | `outgoing_year` + `outgoing_number` (فريدان معاً)، `letter_date`، `person_snapshot` (JSON)، `signatory_name` (نسخة من الإعدادات) |
| تفاصيل الحالة | `family_size`، `housing_type`، `housing_condition`، `rent_amount` + `rent_currency`، `case_description`، `amount` + `currency` (اختياريان كما في دراسة الحالة) |
| المرحلة | `status` |
| قرار المحافظة (ملغى، #365) | `reviewed_at`، `reviewed_by`، `review_note`: الأعمدة باقية لصفوف قديمة تحمل قراراً ولا يكتبها الكود ولا يعرضها، ولم يُحذف عمود |
| الكشف | `batch_id` (فارغ إلى أن يدخل كشفاً) |
| قرار اللجنة | `disbursed_at/by`، `rejected_at/by`، `rejection_reason` |
| النظام | `created_by`، `updated_by`، timestamps، soft deletes |

الفهارس: `(governorate_id, status, created_at)` لقائمة المحافظة، و`(external_person_id, status)` لطلبات الشخص السابقة، و`UNIQUE (outgoing_number, outgoing_year)`، و`batch_id`، و`idx_external_cases_letter_date` و`idx_external_cases_status_letter_date`، و`idx_external_cases_disbursed_at` و`idx_external_cases_rejected_at` لمجاميع لوحة التحكم الشهرية (#207)، وفهرس لكل مفتاح مستخدم أجنبي آخر. بحث شاشة الاعتماد برقم الصادر يمر عبر الفريد، وقفل الصف والبطاقة عبر المفتاح الأساسي، والتصدير بالتدفق `lazyByIdDesc` عبر المفتاح الأساسي.

**`external_case_batches`:** `batch_number` + `batch_year` (فريدان معاً)، `governorate_id`، `created_by`، timestamps (تاريخ الكشف هو `created_at`). يضم كشفاً واحداً من الحالات الإنسانية الجديدة (حتى 100 حالة) لمحافظة واحدة. الفهارس: `uq_external_case_batches_number_year` (UNIQUE)، و`idx_external_case_batches_gov_id` لقائمة المحافظة مرتّبة بالأحدث بلا filesort، و`idx_external_case_batches_year` لفلتر السنة، و`idx_external_case_batches_created_by`. حالات الكشف تُقرأ عبر `idx_external_cases_batch`، والمرشّحة للكشف عبر `(governorate_id, status, created_at)`. كل إنشاء وطباعة وتصدير يُدقَّق (نوع الموضوع `external_case_batch`).

**تسلسل الأرقام:** رقم الصادر ورقم الكشف من `document_sequences` بآلية قفل الصف نفسها (القسم 3.9)، لكن باسمي تسلسل مستقلين (`external_case_outgoing` و`external_case_batch`)، فلا يتحرك تسلسل دراسة الحالة (`case_study_outgoing`) بأي منهما.

**الحذف:** المفاتيح الأجنبية إلى `governorates` و`external_persons` `RESTRICT`، وكذلك إلى الكشف (`batch_id`) كي لا تبقى حالة بحالة «في كشف» بلا كشف، وإلى `users` `SET NULL`.

### 3.15 استقبال الطلبات (`governorate_intake_quotas` و`intake_tickets`)

**`governorates.intake_open`:** `boolean` افتراضه `false`. مفتاح رابط طلب العضوية العام لكل محافظة؛ يقلبه من يملك `member_requests.toggle_intake` لمحافظته، ويقلب أي محافظة من يملك `member_requests.all_governorates`.

**`governorate_intake_quotas`:** `governorate_id` (FK `RESTRICT`)، `period` (`DATE`، أول الشهر بتوقيت العمل)، `quota` (`unsigned smallint`)، `set_by` (FK `SET NULL`)، timestamps. فريد على (`governorate_id`, `period`). لا تقل الحصة عن عدد التذاكر المولّدة لذلك الشهر.

**`intake_tickets`:**

| العمود | النوع | ملاحظة |
|---|---|---|
| `governorate_id` | FK `RESTRICT` | |
| `period` | `DATE` | شهر الحصة المحسوبة عليها التذكرة |
| `code_hmac` | `char(64)` `ascii_bin`، فهرس غير فريد | HMAC-SHA256 للرقم (ثمانية أرقام افتراضياً، `INTAKE_CODE_DIGITS`) بمفتاح `INTAKE_TICKET_KEY`؛ السجل الدائم للرقم، وبه يبحث المدير عن تذكرة بأي حالة |
| `active_code_hmac` | `char(64)` `ascii_bin` null، **فريد** | يساوي `code_hmac` ما دامت التذكرة فعّالة، ويصير `NULL` في معاملة الاستخدام أو الإلغاء (الفردي والجماعي)، وبأمر يومي (`intake:release-expired-codes`) عند الانتهاء، على دفعات من 1000 بمعاملة لكل دفعة. توليد الرقم يفحص التصادم عليه وحده فيعود الرقم المستعمل إلى المجموعة؛ وبه يبحث الرابط العام عن تذكرة فعّالة |
| `code_encrypted` | `text` | الرقم مشفّراً بـ `Crypt` (مفتاح `APP_KEY`)، لعرضه للمدير فقط |
| `expires_at` | `timestamp` | بعد `INTAKE_TICKET_DAYS` (30) يوماً من التوليد |
| `failed_attempts` | `unsigned tinyint` افتراضه 0 | هويات خاطئة على التذكرة من الرابط العام؛ الثالثة تلغيها (`INTAKE_MAX_FAILED_ATTEMPTS`) |
| `last_failed_at` | `datetime` null | وقت آخر هوية خاطئة على التذكرة (#230). مع `failed_attempts` هو كل ما يُحفظ عن محاولة فاشلة: الهوية المكتوبة لا تُحفظ ولا تُسجَّل في التدقيق لأنها قد تكون لشخص آخر أو هجوماً |
| `note` | `string(200)` null | |
| `status` | `active` / `used` / `revoked` | «منتهية» حالة معروضة تُحسب من `expires_at` ولا تُخزَّن |
| `used_at`, `used_person_id`, `used_request_id` | null | تُملأ عند حفظ الطلب من الرابط العام. `used_person_id` FK إلى `persons` و`used_request_id` FK إلى `member_requests`، كلاهما `SET NULL` |
| `verified_person_id` | null | أول شخص نجحت هويته على التذكرة (FR-INT-10): FK إلى `persons` بـ `SET NULL` وفهرس `idx_intake_tickets_verified_person`. يُكتب مرة واحدة تحت قفل الصف، وأي هوية أخرى تفشل. يبقى فارغاً حتى أول تحقق ناجح |
| `revoked_at`, `revoked_by`, `created_by` | null | FK إلى `users` بـ `SET NULL`. إلغاء التذكرة بعد ثلاث هويات خاطئة يملأ `revoked_at` دون `revoked_by` |

الفهارس: (`governorate_id`, `period`, `status`) و(`period`, `governorate_id`, `status`) للإحصاءات، و`code_hmac` (بحث المدير)، و`active_code_hmac` الفريد (الفحص عند التوليد والرابط العام)، و(`active_code_hmac`, `expires_at`) لأمر الإفراج اليومي: يقرأ الصفوف التي ما زالت تحمل رقماً فقط (القيمة `NULL` خارج المدى) ويفحص الانتهاء في الفهرس نفسه، فلا يعيد قراءة كل التذاكر المنتهية القديمة (حلّ محل فهرس `expires_at` وحده)، و`used_person_id` و`used_request_id` و`verified_person_id`. **لا يُخزَّن رقم وطني خام في أي مكان**، ولا يظهر الرقم الصريح في سجل أو كاش أو تدقيق. وفهرس (`governorate_id`, `period`, `used_at`) `idx_intake_tickets_scope_used_at` لفلتر فترة الاستعمال (#230)؛ فلتر المستخدم الذي ولّد يمر على `idx_intake_tickets_created_by`، وفلتر الشخص على `idx_intake_tickets_used_person` بعد تحديد هويات الأشخاص من `persons` بقواعد البحث نفسها.

### 3.16 طلبات الأعضاء (`member_requests`)

ما يكتبه عضو الهيكل في الرابط العام (FR-INT-11). لا رقم وطني فيه: العضو هو `person_id`. الحقول من قواعد `CaseStudyFieldRules` نفسها.

| العمود | النوع | ملاحظة |
|---|---|---|
| `governorate_id` | FK `RESTRICT` | محافظة التذكرة والشخص |
| `person_id` | FK `RESTRICT` إلى `persons` | |
| `active_person_id` | `unsigned bigint` null، **فريد** | يساوي `person_id` لكل طلب جديد ولا يُمسح أبداً (قرار 2026-12-08، #265): الرفض لا يفرّغه، فيبقى القيد الفريد حارساً لطلبين متزامنين لهوية واحدة. فحص «طلب سابق» لا يعتمد عليه بل على `person_id`، فيشمل أي طلب قديم فرغ فيه |
| `ticket_id` | FK `RESTRICT` إلى `intake_tickets`، **فريد**، **null** (#263) | تذكرة واحدة لطلب واحد؛ فارغ للحالة التي تضيفها المحافظة (بلا تذكرة) |
| `source` | `string(10)` افتراضه `link` | `MemberRequestSource`: `link` رابط الطلب، `manual` إضافة يدوية، `import` استيراد إكسل (#263). المضاف من المحافظة يُحفظ `approved` مباشرة و`active_person_id` فيه null فلا يحجز القيد الفريد |
| `status` | `string(10)` افتراضه `pending` | `MemberRequestStatus`: `pending` قيد المراجعة، `approved` معتمد، `rejected` مرفوض |
| `full_name`, `gender`, `birth_date`, `marital_status`, `address`, `phone_primary` | | ما كتبه العضو عن نفسه (`gender` و`marital_status` من `Gender` و`MaritalStatus`) |
| `task_title`, `family_size`, `housing_type`, `housing_condition`, `rent_amount`, `rent_currency`, `case_description` | | حقول دراسة الحالة (`housing_type` من `HousingType`، `rent_currency` من `Currency`) |
| `search_name` | `string(190)` | الاسم بعد `ArabicNormalizer::forSearch` (يحدّثه `MemberRequestObserver`) للبحث بالاسم في بوابة المحافظة، بفهرس FULLTEXT `ft_member_requests_search_name` |
| `reviewed_by`, `reviewed_at`, `rejection_reason` | null | تُملأ في مراجعة المحافظة (PR المراجعة)؛ `reviewed_by` FK إلى `users` بـ `SET NULL` |

فهرس (`person_id`, `source`) باسم `idx_member_requests_person_source` يحل محل `idx_member_requests_person` (#263): فحص «لا طلب مفتوح» للإضافة وفحص رابط الطلب (`source = link` فقط). صلاحية `member_requests.add` لحساب المحافظة ومدير النظام (migration بيانات قابل للعكس).

الفهارس: (`governorate_id`, `created_at`) باسم `idx_member_requests_gov_created` لقائمة البوابة بفلتر الفترة، و`active_person_id` الفريد (حارس السباق عند الحفظ)، و`ticket_id` الفريد، و(`governorate_id`, `status`, `created_at`) لقائمة مراجعة محافظة واحدة، و(`status`, `created_at`) للقائمة عبر المحافظات، و`person_id` باسم `idx_member_requests_person` (فحص «أي طلب سابق للهوية» عند التحقق والحفظ، بأي حالة)، و`reviewed_by`.

### 3.17 موازنات المحافظات (`budget_funds` و`governorate_budget_entries`)

تقرير شهري بشهر وعملة (FR-BUD، #276). البند إما محافظة أو صندوق.

**`budget_funds`**: صناديق التقرير (بنود ليست محافظات). لا حذف، بل تعطيل، لأن حركة أو صرفاً قد يذكرها. يبذر الـ migration صندوقين افتراضيين.

| العمود | النوع | ملاحظة |
|---|---|---|
| `name` | `string(100)` | فريد `uq_budget_funds_name` |
| `sort_order` | `unsignedSmallInteger` | ترتيب ظهورها في التقرير |
| `is_active` | `boolean` | المعطّل لا يُختار عند الصرف ولا يظهر في التقرير إلا بأرقام غير صفرية |

الفهرس: `idx_budget_funds_active_order` (`is_active`, `sort_order`).

**`governorate_budget_entries`**: دفتر **للإضافة فقط**: لا تعديل ولا حذف (النموذج يرفضهما)، والتصحيح حركة جديدة معاكسة بمبلغ سالب. المصروف لا يُخزَّن بل يُحسب حياً.

| العمود | النوع | ملاحظة |
|---|---|---|
| `governorate_id` | FK `RESTRICT`، **null** | محافظة البند؛ يمتلئ أحد `governorate_id` و`budget_fund_id` فقط |
| `budget_fund_id` | FK `RESTRICT` إلى `budget_funds` (`fk_budget_entries_fund`)، null | صندوق البند |
| `currency` | `string(3)` | `Currency`: `USD` أو `ILS` |
| `kind` | `string(10)` | `BudgetEntryKind`: `monthly` (مبلغ شهري، الافتراضي) أو `extra` (رصيد إضافي أو تصحيح) |
| `budget_month` | `date` | أول يوم من شهر الموازنة؛ الحركات القديمة صُيِّرت مبالغ شهرية لشهر تاريخها |
| `amount` | `decimal(12,2)` | موجب = تخصيص، سالب = تصحيح (ولا يكون صفراً) |
| `entry_date` | `date` | يوم العمل بتوقيت العمل |
| `note` | `string(500)` null | **إلزامي** للتصحيح السالب ولتغيير مبلغ شهري غير صفري سابق |
| `created_by` | FK إلى `users` بـ `SET NULL` | |

الفهارس: `idx_budget_entries_month` (`currency`, `budget_month`, `governorate_id`, `budget_fund_id`, `kind`, `amount`) فهرس **مغطٍّ** لتجميعَي التقرير والترحيل فلا يقرأ الجدول، و`idx_budget_entries_fund_date` (`budget_fund_id`, `entry_date`) لصفحة سجل الصندوق، و`idx_budget_entries_gov_date` (`governorate_id`, `entry_date`) لصفحة سجل المحافظة، و`idx_budget_entries_created_by` لمفتاح الـ FK.

**`case_studies.budget_fund_id` و`external_cases.budget_fund_id`**: FK `RESTRICT` إلى `budget_funds` (`fk_case_studies_budget_fund` و`fk_external_cases_budget_fund`)، null، والفهرسان `idx_case_studies_budget_fund` و`idx_external_cases_budget_fund`. القيمة الفارغة = المصروف على محافظة السجل نفسه (فلا يتغير أي صف قائم). تُحفظ عند الاعتماد وتُمسح عند إرجاع الصرف، وتُدقَّق قديماً وجديداً.

**`case_studies.budget_governorate_id` و`external_cases.budget_governorate_id`** (#359): FK `RESTRICT` إلى `governorates` (`fk_case_studies_budget_governorate` و`fk_external_cases_budget_governorate`)، null، والفهرسان `idx_case_studies_budget_governorate` و`idx_external_cases_budget_governorate`. المحافظة التي يُحمَّل عليها المبلغ عند الصرف حين لا تكون محافظة السجل؛ الفارغ = محافظة السجل (فلا يتغير أي صف قائم). لا يُخزَّن مع `budget_fund_id` معاً، ويُمسح عند التراجع. `governorate_id` للسجل لا يتغير أبداً. يُدقَّق قديمها وجديدها.

**أنماط الاستعلام** (`GovernorateBudgetRepository`، بلا حلقات):
- مجاميع الحركات: `SUM(amount)` مجمَّعاً بـ (`governorate_id`, `budget_fund_id`, `kind`) لشهر العملة المطلوب بالفهرس المغطّي `idx_budget_entries_month`.
- مصروف الشهر: `SUM(amount)` على `case_studies` و`external_cases` بحالة `disbursed` حسب `disbursed_at` في [بداية الشهر، بداية التالي) بحدود UTC لشهر العمل بتوقيت العمل، مجمَّعاً بـ (`governorate_id`, `budget_fund_id`, `budget_governorate_id`) ثم تُحسب القاعدة في `BudgetLineRef::charged()`: الصندوق إن وُجد، وإلا المحافظة المختارة، وإلا محافظة السجل؛ وفلتر بند محافظة واحد يستعمل `COALESCE(budget_governorate_id, governorate_id)` مع `budget_fund_id IS NULL`، بالفهارس `idx_case_studies_disbursed_at` و`idx_case_studies_gov_status_date` و`idx_external_cases_disbursed_at` و`idx_external_cases_gov_status_created` و`idx_case_studies_budget_fund` و`idx_external_cases_budget_fund`.
- الترحيل: **تجميع واحد** = مجموع حركات `budget_month < M` ناقص المصروف بـ `disbursed_at` قبل بداية الشهر M؛ قد يكون سالباً. الدراسة المرتجعة تخرج من المصروف تلقائياً.

الاختبار: `tests/Feature/Explain/BudgetExternalExplainTest.php` و`BudgetStudyExplainTest.php`. التدقيق: `log_name = budget` بحدث `created` والموضوع `GovernorateBudgetEntry`.

الـ migrations: `2026_12_21_100001_create_budget_funds_table` و`2026_12_21_100002_add_line_kind_and_month_to_governorate_budget_entries` و`2026_12_21_100003_add_budget_fund_to_disbursed_letters` و`2026_12_24_100001_add_budget_governorate_to_disbursed_records`.

### 3.18 كتب المحافظات (`governorate_letters`)

الكتاب الذي ترسله المحافظة إلى اللجنة بأسماء طلباتها المقبولة (#255). لا يُعدَّل ولا يُحذف بعد حفظه.

| العمود | النوع | ملاحظة |
|---|---|---|
| `governorate_id` | FK `RESTRICT` | |
| `letter_number`, `letter_year` | `unsigned` | رقم الكتاب من تسلسل المحافظة (`document_sequences` باسم `governorate_letter_{id}`) والسنة؛ فريد مع المحافظة |
| `letter_date` | `date` | |
| `governorate_name`, `account_name` | `string(100)` | نسخة من الاسمين وقت الإرسال |
| `note` | `text` null | ملاحظة المحافظة |
| `requests_count` | `unsigned smallint` | |
| `snapshot` | `json` | صفوف `{request_id, name, national_id, phone, region, summary}` كما كانت وقت الإرسال، وهي ما يُطبع. مفتاحان اختياريان `proposed_amount` و`proposed_currency` (#373): الكتب القديمة بلا المفتاحين تُقرأ بلا مبلغ ولا عمود في الـ PDF |
| `created_by`, `opened_by` | FK `SET NULL` | المرسِل ومن فتح الكتاب أولاً |
| `opened_at` | `timestamp` null | أول فتح؛ منه تُحسب «جديد» |

الفهارس: `uq_governorate_letters_number` (`governorate_id`, `letter_year`, `letter_number`)، و`idx_governorate_letters_gov_created` لقائمة المحافظة، و`idx_governorate_letters_created` لقائمة اللجنة، و`idx_governorate_letters_opened` لعدّاد الجديد.

على `member_requests` عمودان: `letter_id` (FK `RESTRICT`، فارغ حتى يُرسل الطلب بكتاب، وطلب واحد في كتاب واحد على الأكثر) و`processed_at` (يملؤه إرسال الكتاب نفسه في #211)، بفهرس (`letter_id`, `processed_at`) لحساب حالة الكتاب. وعمود ثالث `case_study_id` (FK `RESTRICT`، فريد `uq_member_requests_case_study`: طلب واحد يصنع دراسة واحدة) يربط الطلب بدراسته «قيد الانتظار» التي تُنشأ لحظة الإرسال في الـ transaction نفسها (#211).

---

### 3.19 الكشوفات المحفوظة (`saved_lists` و`saved_list_files` و`saved_list_rows`)

الكشف المحفوظ وأوراقه وأسطره كما كتبها الملف (FR-SL). لا حذف soft، ولا تدخل في نسخة البيانات، ولا عمود محافظة أو مهمة مرجعي فيها.

**`saved_lists`**

| العمود | النوع | ملاحظة |
|---|---|---|
| `name` | `string(150)` | اسم الكشف |
| `name_key` | `string(150)` `utf8mb4_bin` | الاسم بعد التوحيد؛ فريد `uq_saved_lists_name` |
| `created_by` | FK `SET NULL` | `idx_saved_lists_created_by` |

**`saved_list_files`**

| العمود | النوع | ملاحظة |
|---|---|---|
| `saved_list_id` | FK `CASCADE` | `idx_saved_list_files_list` |
| `file_sha256`, `sheet_index` | `char(64)` و`unsigned smallint` | فريد معاً `uq_saved_list_files_sheet`: الورقة تُحفظ مرة واحدة |
| `file_name` | `string(190)` | |
| `rows_count`, `ignored_count` | `unsigned int` | |
| `created_by` | FK `SET NULL` | `idx_saved_list_files_created_by` |

**`saved_list_rows`**

| العمود | النوع | ملاحظة |
|---|---|---|
| `saved_list_id` | FK `CASCADE` | `idx_saved_list_rows_list` |
| `saved_list_file_id` | FK `CASCADE` | فريد مع `row_number`: `uq_saved_list_rows_row` |
| `row_number` | `unsigned int` | سطر Excel |
| `name`, `search_name` | `string(190)` null و`string(255)` | الاسم كما في الملف، وصيغة البحث |
| `national_id`, `national_id_text`, `phone_text` | `string` null | الرقم المقروء، ونصا الملف |
| `event_date`, `event_date_text` | `date` null و`string(40)` null | |
| `task_text`, `governorate_text` | `string` null | |
| `phone_secondary_text`, `sector_text`, `region_text`, `gender_text` | `string(60)`، `string(100)`، `string(100)`، `string(20)` null | باقي أعمدة الملف كما كُتبت |
| `cut_fields` | `json` null | أسماء الأعمدة التي قُص نصها |
| `diff_fields` | `json` null | الحقول التي يختلف فيها السطر المربوط عن الهيكل عند آخر مقارنة؛ الفارغ يعني لا اختلاف أو أنه حُسم. قراءة سطر واحد تحسبها من الحالي |
| `person_id` | FK `RESTRICT`، null | `idx_saved_list_rows_person` |
| `link_source`, `wait_reason` | `string` `ascii_bin` null | `SavedListLinkSource` و`SavedListWaitReason` |

قاعدة: `person_id` فارغ ⇔ `link_source` فارغ ⇔ `wait_reason` غير فارغ. لا فريد على (الكشف، الشخص)، فقد يتكرر الشخص في كشف. الفهرس `idx_saved_list_rows_waiting` (`saved_list_id`, `wait_reason`).

الـ migrations: `2026_12_26_100001_create_saved_lists_tables` (ثلاثة جداول جديدة، بلا تغيير جدول قائم) و`2026_12_26_100002_add_saved_lists_permissions` (بيانات فقط)، ثم `2026_12_28_100001_widen_saved_list_tables` (أعمدة `saved_list_rows` الجديدة، ويصبح `saved_lists.kind` يقبل الفارغ) و`2026_12_28_100002_drop_saved_list_kind` (يُنفَّذ بعد تشغيل الكود الجديد). للكشف اسم فقط، بلا نوع.

---

### 3.20 بيانات الشهداء (`martyrs` و`martyr_relatives` و`martyr_updates`)

وحدة مستقلة (FR-MAR) لا تقرأ `persons` ولا تكتب فيه. الـ migrations بأسماء `2027_01_02_1000NN_*`، إضافية فقط.

**`martyrs`** (بلا soft delete)

| العمود | النوع | ملاحظات |
|---|---|---|
| `national_id` | `string(20)` null، فريد | كما كُتب في الملف، ويُقبل رقم تحقق خاطئ |
| `full_name`, `search_name` | `string(150)` | `search_name` بعد `ArabicNormalizer::forSearch`، مفهرس |
| `birth_date`, `martyrdom_date` | `date` null | |
| `gender`, `marital_status` | null | |
| `is_employed`, `employer`, `job_title`, `salary`, `salary_currency` | null | `salary` بنوع `decimal(12,2)` |
| `governorate_id` | FK null، مفهرس | |
| `rank`, `rank_other`, `org_area` | null | `rank_other` المسمى الحر عند «أخرى» |
| `agent_name`, `agent_relation`, `agent_national_id`, `agent_phone`, `agent_phone_alt` | null | |
| `housing_status`, `address` | null | |
| `before_governorate_id`, `before_area`, `family_governorate_id`, `family_area`, `info_source` | null | |
| `import_note` | `string(500)` null | ما في الملف وليس له حقل: الحالة، الملاحظات، القاطع، جوال الشهيد |
| `link_status` | `string(20)` افتراضه `open`، مفهرس | `MartyrLinkStatus`؛ الرابط العام يفتح عند `open` فقط |
| `created_by`, `updated_by` | FK `users` null | |

**`martyr_relatives`:** `martyr_id` (FK `CASCADE`)، و`kind` (`spouse`/`child`)، و`position`، و`full_name`، و`national_id`، و`gender`، و`birth_date`، و`health_status`، و`is_alive`. فهرس (`martyr_id`, `kind`, `position`).

**`martyr_updates`:** `martyr_id` (FK `RESTRICT`، **فريد**: تحديث واحد لكل شهيد للأبد، وهو حارس السباق بين إرسالين)، و`status`، و`data` (JSON للنموذج المدقَّق)، و`review_note`، و`reviewed_by`، و`reviewed_at`. فهرس (`status`, `id`).

**الاستيراد (`martyrs:import`):** ورقة واحدة فيها بيانات، وصف العناوين ضمن أول ثمانية صفوف يحوي الاسم ورقم الهوية. عمود «رقم الهوية» أو «رقم الجوال» الواقع بعد اسم الوكيل يخص الوكيل، والعمود بلا عنوان الذي يحوي تواريخ هو تاريخ الاستشهاد. المسمى المطابق لإحدى الرتب الخمس يصبح رتبة، وغيره «أخرى» مع نصه. متزوج/ة متزوج، وأعزب وآنسة أعزب، ومطلق/ة ومنفصلة مطلق، وأرمل/ة أرمل. الجنس من صيغ المؤنث، أو صلة وكيل منتهية بـ«ها» (أنثى) أو «زوجته» (ذكر)، وإلا فارغ. مكان النزوح يصبح `family_area` و`housing_status = displaced`. الجوال ذو 9 أرقام يبدأ بـ5 يأخذ صفراً، وجوالان في خانة واحدة يصبحان الأساسي والبديل. يُتخطى: رقم هوية مخزن أو مكرر في الملف، وصف بلا هوية واسمه موجود في المحافظة نفسها. كل سجل جديد `link_status = open`.

## 4. الـ Enums

كلها `string` backed enums تحت `App\Enums`، وفي كل واحد `label(): string` يعيد النص العربي. الأعمدة المقابلة `VARCHAR` (القسم 2.5). كل enum له اختبار وحدة يتأكد أن لكل case تسمية غير فارغة.

### 4.1 `App\Enums\IdStatus` (حالة الهوية)

| القيمة | التسمية | المعنى |
|---|---|---|
| `valid` | سليمة | 9 أرقام وخانة التحقق صحيحة |
| `invalid_checksum` | خانة تحقق غلط | 9 أرقام لكن خانة التحقق لا تطابق. تُخزَّن الهوية في `national_id` |
| `invalid_format` | صيغة غلط | ليست 9 أرقام (8، 10، «30»، `#VALUE!`، نص). `national_id = NULL` والقيمة في `national_id_raw` |
| `missing` | مفقودة | لا قيمة |

الدالة المساعدة `needsReview(): bool` تعيد `true` لكل قيمة غير `valid`.

### 4.2 `App\Enums\Gender`

| القيمة | التسمية |
|---|---|
| `male` | ذكر |
| `female` | أنثى |

### 4.3 `App\Enums\MaritalStatus`

التسمية تتبع الجنس كما بالكتاب. `label(?Gender $gender = null)`:

| القيمة | ذكر | أنثى | الجنس غير معروف |
|---|---|---|---|
| `married` | متزوج | متزوجة | متزوج/ة |
| `single` | أعزب | آنسة | أعزب/آنسة |
| `widowed` | أرمل | أرملة | أرمل/ة |
| `divorced` | مطلق | مطلقة | مطلق/ة |

### 4.4 `App\Enums\HousingType`

| القيمة | التسمية |
|---|---|
| `owned` | ملك |
| `rented` | إيجار |
| `displaced_tent` | نازح - خيمة |
| `displaced_shelter` | نازح - مركز إيواء |
| `hosted_by_relatives` | استضافة عند أقارب |
| `destroyed` | بيت مدمّر |

`requiresRent(): bool` تعيد `true` للقيمة `rented` فقط.

### 4.5 `App\Enums\Currency`

| القيمة | التسمية | الرمز |
|---|---|---|
| `USD` | دولار | `$` |
| `ILS` | شيكل | `₪` |

### 4.6 `App\Enums\CaseStudyStatus`

| القيمة | التسمية |
|---|---|
| `pending` | قيد الانتظار |
| `disbursed` | تم الصرف |
| `rejected` | مرفوضة |

مصفوفة الانتقالات (يطبّقها `DisbursementService` ويرفض غيرها بـ 422، وكل انتقال يُسجَّل بنفس الـ transaction):

| من | إلى | الصلاحية | شرط |
|---|---|---|---|
| `pending` | `disbursed` | `disbursements.approve` | تأكيد صريح |
| `pending` | `rejected` | `disbursements.reject` | `rejection_reason` إجباري |
| `disbursed` | `pending` | `disbursements.revert` | سبب إجباري (حتى 500 حرف)؛ يصفّر `disbursed_at/by` |
| `rejected` | `pending` | `disbursements.revert` | سبب إجباري (حتى 500 حرف)؛ يصفّر `rejected_at/by` و`rejection_reason` |

أي انتقال آخر (مثلاً `disbursed` → `rejected`) ممنوع. كل انتقال يجري تحت `lockForUpdate` على صف الدراسة ويتحقق من الحالة الحالية بعد القفل (فلا يتجاوز مستخدمان بعضهما). سبب «التراجع» يُحفظ في `activity_log.properties` (لا عمود له، القسم 10) **مع الحالة السابقة كاملة** (`previous_status` و`disbursed_at/by` أو `rejected_at/by/rejection_reason` قبل التصفير) لأن الأعمدة تُصفَّر. الصلاحية `disbursements.revert` افتراضياً لدور «مدير النظام» فقط.

### 4.7 `App\Enums\PersonSource`

| القيمة | التسمية |
|---|---|
| `import` | استيراد |
| `manual` | يدوي |

### 4.8 `App\Enums\RoleSource`

يُستخدم في `person_roles.source` و`source_records.source` (بدون `manual`) و`data_reviews.*_source`.

| القيمة | التسمية |
|---|---|
| `main` | الملف الأساسي |
| `allowance` | كشف النثرية وأمناء السر |
| `leadership` | هيئة القيادة |
| `councils` | المجالس التنظيمية |
| `manual` | يدوي |

`councils` لا يأتي من `persons:import` بل من الأمر `persons:merge-list` (دمج قائمة أعضاء المجالس التنظيمية مرة واحدة على الخادم): دوره «عضو مجلس تنظيمي» بلا لجنة ولا مهمة، وسجلات مصدره في `source_records` بمفاتيح `raw_data` ثابتة (الاسم تحت «الاسم رباعي» ليلتقطه `PersonOtherNamesService`)، ولا يحتاج `person_roles.source` (varchar 12) إلى ترحيل. وصف قواعد حلّ الصفوف بلا هوية صالحة (اسم مطابق، اسم مع محافظة الكتلة، الاسم الأول والعائلة) في FR-IMP-11 من `docs/SRS.md`، ولا يضيف أعمدة.

### 4.9 `App\Enums\DataReviewType`

| القيمة | التسمية | متى تُنشأ |
|---|---|---|
| `name_conflict` | اختلاف اسم | نفس الهوية بين ملفين واسمان مختلفان بعد التطبيع |
| `duplicate_id_different_name` | هوية مكررة باسم مختلف | نفس الهوية مرتين في نفس الملف باسمين مختلفين، السجل الثاني لم يُدمج |
| `governorate_conflict` | اختلاف محافظة | محافظتان مختلفتان لنفس الشخص |
| `sector_conflict` | اختلاف قاطع | |
| `region_conflict` | اختلاف منطقة | |
| `phone_conflict` | اختلاف جوال | رقمان صالحان مختلفان وكلا خانتي الجوال مشغولة |
| `gender_conflict` | اختلاف جنس | قيمتان مختلفتان في ملف القيادة |
| `invalid_id` | هوية غير صالحة | `invalid_checksum` أو `invalid_format` |
| `missing_id` | هوية مفقودة | صف بلا هوية |
| `lookup_unresolved` | قيمة غير معروفة | قاطع/منطقة/مهمة/لجنة/محافظة لم تُربط بقيمة مرجعية (الحقل بالعمود `field`) |

### 4.10 `App\Enums\DataReviewStatus`

| القيمة | التسمية |
|---|---|
| `open` | مفتوحة |
| `resolved` | تمت المعالجة |
| `dismissed` | تم التجاهل |

### 4.11 `App\Enums\ImportRunStatus`

| القيمة | التسمية |
|---|---|
| `running` | قيد التنفيذ |
| `completed` | مكتملة |
| `failed` | فشلت |

### 4.12 `App\Enums\ExternalCaseStatus`

| القيمة | التسمية |
|---|---|
| `governorate_approved` | جديدة |
| `in_batch` | بالكشف |
| `disbursed` | تم الصرف |
| `rejected` | مرفوضة |

الانتقالات المسموحة (`canTransitionTo`)، وغيرها ممنوع بما فيها البقاء في الحالة نفسها:

| من | إلى |
|---|---|
| `governorate_approved` | `in_batch` |
| `in_batch` | `disbursed`، `rejected` |
| `disbursed`، `rejected` | `in_batch` (تراجع الأدمن بسبب) |

لا قرار للمحافظة بعد #365: الحالة تُنشأ `governorate_approved` ويكتب الكود المرحلة صراحةً عند الإدخال، والقيمة الافتراضية للعمود `status` هي `governorate_approved`. القيمتان القديمتان `pending_governorate` و`governorate_declined` لم تعودا في الـ enum، وحوّلهما الـ migration `2026_12_24_100002` إلى `governorate_approved` بتحديث واحد دون المساس بـ `updated_at`. التعديل والحذف مسموحان فقط وهي `governorate_approved` وبلا كشف (`batch_id` فارغ)، والفحص يُعاد على الصف المقفول داخل الـ transaction. قيد التدقيق القديم يبقى بقيمه القديمة وتُعرض تسميتها بالعربية.

### 4.13 `App\Enums\SavedListKind`

| القيمة | التسمية | تسمية عمود التاريخ |
|---|---|---|
| `martyrs` | شهداء | تاريخ الاستشهاد |
| `general` | عام | التاريخ |

### 4.14 `App\Enums\SavedListLinkSource`

| القيمة | التسمية |
|---|---|
| `id` | برقم الهوية |
| `phone` | بالاسم والجوال |
| `added` | أضافه هذا الكشف |
| `user` | ربط يدوي |

### 4.15 `App\Enums\SavedListWaitReason`

| القيمة | التسمية |
|---|---|
| `no_name` | السطر بلا اسم |
| `name_cut` | الاسم طويل جداً وقُص |
| `short_name` | الاسم أقل من ثلاثة أسماء |
| `bad_id` | رقم الهوية غير صحيح |
| `id_other_name` | رقم الهوية مسجل باسم مختلف |
| `id_shared` | أكثر من سجل بهذا الرقم |
| `id_deleted` | صاحب رقم الهوية محذوف من الهيكل |
| `namesake` | يوجد أكثر من سجل بهذا الاسم |
| `possible_same` | قد يكون مسجلاً في الهيكل |
| `needs_check` | يحتاج تأكيداً قبل الإضافة |
| `deleted_same_name` | يوجد سجل محذوف بالاسم نفسه |
| `repeated_in_file` | مكرر في الملف |
| `add_failed` | تعذرت الإضافة إلى الهيكل |
| `unlinked` | فُك الربط |
| `name_only` | اسم بلا بيانات، قد يكون توقيعاً أو ملاحظة |

---

### 4.16 Enums بيانات الشهداء

| Enum | القيم |
|---|---|
| `MartyrRank` | `section_secretary` أمين سر شعبة، `region_member` عضو منطقة، `sector_member` عضو قاطع، `council_member` عضو مجلس تنظيمي، `arena_member` عضو ساحة، `other` أخرى |
| `MartyrLinkStatus` | `open` بانتظار التحديث، `pending` قيد المراجعة، `closed` محدّث، `rejected` تحديث مرفوض |
| `MartyrUpdateStatus` | `pending` قيد المراجعة، `approved` معتمد، `rejected` مرفوض |
| `HealthStatus` | `healthy` معافى، `motor` إعاقة حركية، `visual` إعاقة بصرية، `hearing` إعاقة سمعية، `mental` إعاقة ذهنية |
| `HousingStatus` | `resident` إقامة، `displaced` نزوح |
| `InfoSource` | `family` أحد أفراد الأسرة، `relative` قريب، `official` مسؤول تنظيمي، `other` مصدر آخر |
| `MartyrRelativeKind` | `spouse` زوج/ة، `child` ابن/ة |
| `SalaryCurrency` | `ILS` شيكل، `JOD` دينار، `USD` دولار (مستقل عن `Currency` الذي يقود الموازنات) |

ويُعاد استعمال `Gender` و`MaritalStatus`.

---

## 5. مواصفات التطبيع

كل الدوال في `App\Support`، **نقية** (بلا قاعدة بيانات ولا حالة)، وتقبل `mixed` وتُرجع نوعاً ثابتاً. كل جدول «دخل ← خرج» أدناه يُنفَّذ كما هو بـ Pest dataset. الخرج بين `«»` لا يشمل علامات الاقتباس. الرمز `␣` مسافة، و`‹…›` قيمة تولّدها الـ factory.

### 5.1 `ArabicNormalizer::forSearch(?string $text): string`

**الترتيب إلزامي** (تغيير الترتيب يغيّر النتيجة):

| # | الخطوة | التفصيل |
|---|---|---|
| 1 | `null` ← `''` | |
| 2 | Unicode **NFKC** | يفك أشكال العرض (ﻻ ← لا) ويحوّل NBSP وفراغات Unicode إلى مسافة عادية |
| 3 | حذف الرموز المخفية | `U+200B`–`U+200F` (ZWSP، ZWNJ، ZWJ، LRM، RLM)، `U+202A`–`U+202E`، `U+2060`–`U+2064`، `U+2066`–`U+2069`، `U+FEFF` (BOM)، `U+00AD`، `U+061C`، `U+180E` |
| 4 | حذف التشكيل | `U+064B`–`U+065F`، `U+0670`، وعلامات القرآن `U+06D6`–`U+06DC`، `U+06DF`–`U+06E4`، `U+06E7`، `U+06E8`، `U+06EA`–`U+06ED` |
| 5 | حذف التطويل | `U+0640` |
| 6 | توحيد الحروف | `أ إ آ ٱ` ← `ا`؛ `ة` ← `ه`؛ `ى` ← `ي`؛ `ؤ` ← `و`؛ `ئ` ← `ي`؛ `ء` (منفردة) تُحذف؛ الفارسية `ی` ← `ي`، `ک` ← `ك` |
| 7 | الأرقام | الهندية `٠-٩` والفارسية `۰-۹` ← `0-9` |
| 8 | حروف لاتينية | `mb_strtolower` |
| 9 | الرموز | كل ما ليس حرفاً (`\p{L}`) أو رقماً (`\p{N}`) أو مسافة يُستبدل بمسافة (نقطة، شرطة، فاصلة عربية `،`، شرطة مائلة، أقواس، علامات اقتباس) |
| 10 | المسافات | طيّ أي تتابع مسافات إلى واحدة، ثم `trim` |
| 11 | دمج «عبد ال…» | بعد التقسيم على المسافة: إذا الكلمة `عبد` وتليها كلمة تبدأ بـ `ال` وطولها > 2، تُدمجان: `عبد`+`الرحمن` ← `عبدالرحمن` |
| 12 | دمج «ابو» | بعد الخطوة 11: كل كلمة `ابو` تُدمج مع الكلمة التالية إن وُجدت. تتم الخطوة 11 قبل 12 فيصير «ابو عبد الله» ← `ابوعبدالله` |
| 13 | إعادة التجميع | الكلمات بمسافة واحدة |

**قرار ؤ وئ:** `ؤ ← و` و`ئ ← ي` لأن الكتابات `مؤمن/مومن` و`هيئة/هيية` تتبادل كثيراً بالإدخال اليدوي، والاصطدام بين اسمين مختلفين فعلاً نادر جداً، والبحث يُفضَّل أن يكون متسامحاً. الحرف `ء` المنفرد يُحذف لنفس السبب.

**خصائص يجب اختبارها:**
- **Idempotent:** `forSearch(forSearch(x)) === forSearch(x)`.
- **ترتيب الكلمات محفوظ** (الترتيب غير مهم للبحث لكنه لا يُغيَّر في التخزين).
- لا يُرجع `null` أبداً.

| الدخل | الخرج |
|---|---|
| `␣␣محمد␣␣␣أحمد␣` | `محمد احمد` |
| `مُحَمَّد` | `محمد` |
| `علِيّ` | `علي` |
| `محـــمد` | `محمد` |
| `إبراهيم` | `ابراهيم` |
| `آمنة` | `امنه` |
| `فاطمة` | `فاطمه` |
| `موسى` | `موسي` |
| `مرأة` | `مراه` |
| `مراة` | `مراه` |
| `مؤمن` | `مومن` |
| `مومن` | `مومن` |
| `هيئة` | `هييه` |
| `شيء` | `شي` |
| `عبد الرحمن` | `عبدالرحمن` |
| `عبد␣␣الله محمد` | `عبدالله محمد` |
| `عبدالرحمن` | `عبدالرحمن` |
| `عبد ربه` | `عبد ربه` |
| `عبد ال` | `عبد ال` |
| `أبو علي` | `ابوعلي` |
| `أبوعلي` | `ابوعلي` |
| `ابو` | `ابو` |
| `أبو عبد الله` | `ابوعبدالله` |
| `أبو عين` | `ابوعين` |
| `أبوعين` | `ابوعين` |
| `محمد`+`U+200F`+`␣أحمد` (RLM) | `محمد احمد` |
| `محمد`+`U+00A0`+`أحمد` (NBSP) | `محمد احمد` |
| `محمد`+`U+200D`+`أحمد` (ZWJ داخل الاسم) | `محمداحمد` |
| `علي١٢` | `علي12` |
| `محمد-أحمد` | `محمد احمد` |
| `محمد (أبو علي)` | `محمد ابوعلي` |
| `MOHAMMAD␣Ali` | `mohammad ali` |
| `ﻻ` (U+FEFB) | `لا` |
| `` (فارغ) / `null` | `` |

ملاحظة: الدمج يعني أن البحث بكلمة `الرحمن` لا يطابق `عبدالرحمن` (الـ FULLTEXT يطابق بدايات الكلمات فقط). مقبول لأن المستخدم يكتب الاسم الكامل، ولأن البحث بـ `عبد الرحمن` أو `عبدالرحمن` يعطي النتيجة ذاتها.

### 5.2 `ArabicNormalizer::forDisplay(?string $text): string`

تنظيف خفيف **يحفظ الحروف الأصلية** (همزات، تاء مربوطة، ألف مقصورة).

| # | الخطوة |
|---|---|
| 1 | `null` ← `''`؛ Unicode **NFC** (لا NFKC حتى لا تتغير الحروف) |
| 2 | حذف الرموز المخفية (نفس قائمة 5.1 خطوة 3)؛ فراغات Unicode الخاصة (NBSP وغيرها) ← مسافة |
| 3 | حذف التشكيل والتطويل (نفس 5.1 خطوتان 4 و5) |
| 4 | الفارسية `ی` ← `ي`، `ک` ← `ك` (نفس الحرف بشكل لوحة مفاتيح مختلف) |
| 5 | الأرقام الهندية والفارسية ← غربية |
| 6 | طيّ المسافات و`trim` |

لا يُدمج «عبد ال» ولا «ابو»، ولا يُحوَّل لأحرف صغيرة، ولا تُزال الرموز.

| الدخل | الخرج |
|---|---|
| `␣␣أبو␣␣علي␣` | `أبو علي` |
| `مُحَمَّد` | `محمد` |
| `إبراهيم` | `إبراهيم` |
| `فاطمة` | `فاطمة` |
| `موسى` | `موسى` |
| `محـــمد` | `محمد` |
| `عبد`+`U+00A0`+`الله` | `عبد الله` |
| `علي١٢` | `علي12` |
| `Ali-Ahmad` | `Ali-Ahmad` |

### 5.3 `App\Support\NationalId`

الواجهة:

```php
NationalId::inspect(mixed $value): NationalIdResult
// NationalIdResult { ?string $normalized; IdStatus $status; ?string $raw }
NationalId::hasValidChecksum(string $nineDigits): bool
```

**أ) التنظيف** (بالترتيب):

| # | الخطوة |
|---|---|
| 1 | `null`، `''`، أو مسافات فقط ← `status = missing`، `normalized = null`، `raw = null`. القيم المنطقية تُعامل كـ `missing` |
| 2 | `int` ← نص. `float` (الخلية الرقمية من OpenSpout): إذا كانت عدداً صحيحاً وأقل من 1e15 ← `sprintf('%.0f')`، وإلا ← `invalid_format` |
| 3 | النص: NFKC، حذف الرموز المخفية (5.1 خطوة 3)، حذف **كل** المسافات (بما فيها الداخلية)، حذف `'` من البداية و`+` |
| 4 | الأرقام الهندية والفارسية ← غربية |
| 5 | قيمة تبدأ بـ `#` (أخطاء إكسيل مثل `#VALUE!`) ← `invalid_format` والـ raw كما هي |
| 6 | **الصيغة العلمية** `^(\d+)(?:\.(\d+))?[eE]\+?(\d+)$`: تُفك إلى أرقام فقط **بشرط** أن يكون عدد أرقام الكسر يساوي الأس تماماً (لا أصفار مُلحقة). وإلا فقد الرقم دقته ← `invalid_format` |
| 7 | `^(\d+)\.0+$` ← الجزء الصحيح (شطب `.0`). أي كسر آخر ← `invalid_format` |
| 8 | إن بقي غير أرقام فقط ← `invalid_format` (raw = المنظّف، بحد أقصى 40 حرفاً) |

**ب) الحالة:**

| بعد التنظيف | الحالة | `normalized` | `raw` |
|---|---|---|---|
| لا قيمة | `missing` | NULL | NULL |
| 9 أرقام وخانة التحقق صحيحة | `valid` | الأرقام | NULL |
| 9 أرقام وخانة التحقق خاطئة | `invalid_checksum` | الأرقام | الأرقام |
| 9 أرقام كلها متطابقة (مثل أصفار) | `invalid_format` | NULL | الأرقام |
| أي طول آخر (8، 10، 2 ...) | `invalid_format` | NULL | المنظّف |
| غير رقمي، `#...`، علمي فاقد الدقة | `invalid_format` | NULL | المنظّف أو الأصلي |

**ج) قرار 8 و10 أرقام:** تُصنَّف `invalid_format` وتُخزَّن في `national_id_raw` فقط، و`national_id = NULL`. **لا حشو بصفر ولا قصّ.** السبب: الحشو (ضياع الصفر الأولي) أو القص (رقم زائد) تخمين قد يطابق شخصاً آخر فيدمج سجلين خطأ. يُنشأ صف `invalid_id` في المراجعة، ويصححه إنسان.

**د) خانة التحقق:** الأوزان `1,2,1,2,...` من اليسار على الأرقام التسعة؛ كل ناتج ضرب > 9 يُطرح منه 9؛ تُجمع النواتج؛ الهوية صحيحة إذا `المجموع % 10 === 0`.

مثال محلول بأرقام نمطية مفصولة بمسافات (لا هوية حقيقية):

| الرقم | 1 | 2 | 3 | 4 | 5 | 6 | 7 | 8 | 9 |
|---|---|---|---|---|---|---|---|---|---|
| الوزن | 1 | 2 | 1 | 2 | 1 | 2 | 1 | 2 | 1 |
| الناتج | 1 | 4 | 3 | 8 | 5 | 12 ← 3 | 7 | 16 ← 7 | 9 |

المجموع 47 ← `invalid_checksum`. باستبدال الرقم التاسع بـ 2 يصير المجموع 40 ← صحيحة. هذا المثال هو اختبار الوحدة الوحيد الذي يحتوي أرقاماً حرفية، وتُكتب بالاختبار مولّدة بمساعدة `FakeNationalId::withChecksum()`.

| الدخل | الحالة | normalized |
|---|---|---|
| `‹VALID›` (نص) | valid | هو نفسه |
| `‹VALID›.0` | valid | `‹VALID›` |
| `‹VALID›` بأرقام هندية | valid | `‹VALID›` بغربية |
| `‹VALID›` مع مسافة داخلية وNBSP ورمز مخفي | valid | `‹VALID›` |
| `float` عدد صحيح بقيمة `‹VALID›` | valid | `‹VALID›` |
| `int` بقيمة `‹VALID›` | valid | `‹VALID›` |
| صيغة علمية كاملة الدقة (كسر بعدد أرقام الأس) | valid أو invalid_checksum حسب الرقم | الأرقام |
| `4.01E+8` (فاقد الدقة، نص) | invalid_format | NULL |
| `‹VALID_WITH_LAST_DIGIT_CHANGED›` | invalid_checksum | الأرقام |
| 8 أرقام | invalid_format | NULL |
| 10 أرقام | invalid_format | NULL |
| `30` | invalid_format | NULL |
| `#VALUE!` | invalid_format | NULL |
| `abc123` | invalid_format | NULL |
| `000000000` | invalid_format | NULL |
| `''`، `null`، `'␣'` | missing | NULL |

### 5.4 `App\Support\PhoneNormalizer`

الواجهة: `PhoneNormalizer::normalize(mixed $value): ?string` (يعيد `05XXXXXXXX` أو `null`)، و`PhoneNormalizer::extract(mixed $value, int $max = 2): list<string>` لخلية فيها أكثر من رقم.

| # | الخطوة |
|---|---|
| 1 | `null`، `''`، `bool`، وكائنات التاريخ (`DateTimeInterface`، لأن إكسيل يحوّل بعض الأرقام لتواريخ) ← `null` |
| 2 | `int`/`float` ← نص (عدد صحيح فقط، `sprintf('%.0f')`)؛ كسر ← `null` |
| 3 | النص: NFKC، حذف الرموز المخفية، الأرقام الهندية ← غربية، `trim` |
| 4 | إن احتوى حرفاً (عربياً أو لاتينياً) ← `null` («لم تستلم»، «لا يوجد»، «جوال»...) |
| 5 | فصل الأرقام المتعددة بـ `/ \ , ; ، |` وسطر جديد (لـ `extract`)؛ `normalize` يأخذ **أول رقم صالح** |
| 6 | لكل مرشح: شطب `^(\d+)\.0+$` ← الجزء الصحيح؛ الصيغة العلمية كما بـ 5.3 (خطوة 6) |
| 7 | حذف الفواصل: مسافات، `-`، `.`، `(`، `)` |
| 8 | **البادئة الدولية:** إذا بدأ بـ `+` أو `00` أُزيل (`00` فقط)، ثم إن بدأ الباقي بـ `970` أو `972` وطوله 12 (أو 13 والباقي يبدأ بـ `0`) أُزيلت البادئة. مثال `+970 (0)59...` |
| 9 | **الصيغة المحلية:** 10 أرقام تطابق `^05\d{8}$` ← كما هي. 9 أرقام تطابق `^5\d{8}$` ← يُضاف `0` في البداية (ضاع الصفر في إكسيل) |
| 10 | أي شيء آخر ← `null` (أرضي `08...`، 11 رقماً، 8 أرقام) |
| 11 | الأرقام الثمانية بعد `05` كلها رقم واحد مكرر (مثل أصفار) ← `null` |

**القرار بشأن القيم غير الصالحة:** تصير `null` في `persons`، والقيمة الأصلية محفوظة تلقائياً في `source_records.raw_data`. **لا تُنشأ صفوف مراجعة** للجوالات الغلط، لأنها كثيرة وقليلة الفائدة وستغرق قائمة المراجعة. يُعدّ المهمَل في `import_runs.phones_discarded` وفي `stats` حسب المصدر.

| الدخل | الخرج |
|---|---|
| `059XXXXXXX` (10 أرقام) | نفسه |
| `59XXXXXXX` (9 أرقام، الصفر ضاع) | `059XXXXXXX` |
| `59XXXXXXX.0` / عدد صحيح 9 أرقام | `059XXXXXXX` |
| `+970␣59XXXXXXX` | `059XXXXXXX` |
| `00970␣59XXXXXXX` | `059XXXXXXX` |
| `970␣59XXXXXXX` (12 رقماً) | `059XXXXXXX` |
| `+972␣59XXXXXXX` | `059XXXXXXX` |
| `+970 (0)59XXXXXXX` | `059XXXXXXX` |
| `059-XXX-XXXX` / `059.XXX.XXXX` / `(059)␣XXX␣XXXX` | `059XXXXXXX` |
| أرقام هندية | غربية ثم القواعد |
| `059XXXXXXX␣/␣056XXXXXXX` | `normalize`: الأول. `extract`: الاثنان |
| `لم تستلم` | `null` |
| `جوال 059XXXXXXX` | `null` (يحتوي حروفاً) |
| كائن تاريخ | `null` |
| `08XXXXXXX` (أرضي) | `null` |
| `059XXXXXXXX` (11 رقماً) | `null` |
| `05` + ثمانية أصفار | `null` |
| `''`، `null` | `null` |

**استخدام `extract` في الاستيراد:** خلية «الجوال الأساسي» تعطي `phone_primary` (الأول) ثم `phone_secondary` (الثاني) إذا فارغ. خلية الجوال الثاني تُعالَج بـ `normalize`.

### 5.5 مطابقة القيم المرجعية (Lookup matching)

**`name_normalized`** = `ArabicNormalizer::forSearch(name)`، يشمل دمج «ابو» و«عبد ال». لذلك `أبوعين` و`أبو عين` يتطابقان تلقائياً قبل أي alias. يُحسب في الـ Model عند الحفظ ولا يُكتب يدوياً.

**ترتيب حل قيمة خام** `LookupResolver::resolve(type, rawValue, scopeId)` (كله على خرائط في الذاكرة، بلا استعلام):

| # | الخطوة | النتيجة |
|---|---|---|
| 0 | `n = forSearch(raw)`؛ إن كان فارغاً ← `Unresolved(empty)` بلا مراجعة | |
| 1 | alias **مقيَّد بالنطاق**: `(type, scope_id = scopeId, n)` | الهدف |
| 2 | alias **عام**: `(type, scope_id = 0, n)` | الهدف |
| 3 | مطابقة اسم داخل الأب: `(parentId = scopeId, n)` | المعرّف |
| 4 | مطابقة اسم **فريدة عالمياً** (للقاطع والمنطقة عند غياب الأب فقط): إذا ظهر `n` عند أب واحد فقط | المعرّف |
| 5 | غير ذلك | `Unresolved(raw)` |

ترتيب الأولوية (alias قبل الاسم) مقصود: الـ alias تصحيح صريح من الأدمن، فيعلو على مطابقة الاسم الحرفية.

**نطاق كل نوع:** `governorate`، `org_task`، `committee` ← `scopeId = 0`؛ `sector` ← معرّف المحافظة؛ `region` ← معرّف القاطع. الحل بالترتيب: محافظة، ثم قاطع، ثم منطقة. إذا حُلّ القاطع بالخطوة 4 والمحافظة فارغة، تُملأ المحافظة من `sector.governorate_id`. إذا تعارضت المحافظة المحلولة مع محافظة القاطع، يبقى القاطع والمنطقة `NULL` ويُسجَّل `lookup_unresolved`.

أمثلة (alias توضيحي: `sector`، النطاق = محافظة بيرسالم، `وسط` ← `وسط بيرسالم`؛ الأسماء البديلة الحقيقية في CSV محلي يُمرَّر بـ `--aliases`):

| النوع | الدخل | النطاق | النتيجة |
|---|---|---|---|
| sector | `وسط` | بيرسالم | `وسط بيرسالم` (الخطوة 1) |
| sector | `وسط` | الوادي | حسب الخطوات 2-4: تطابق اسم قاطع حقيقي باسم `وسط` في محافظة الوادي إن وُجد، وإلا غير محلولة. **لا يتأثر بالـ alias المقيَّد** |
| sector | `وسط` | غير معروف | الخطوة 4: غير فريد ← غير محلولة |
| org_task | `مرأة` ثم `مراة` | 0 | نفس القيمة (يتطابقان بالتطبيع) |
| region | `أبو عين` | قاطع س | تطابق `ابوعين` داخل القاطع س |
| committee | نص غير معروف | 0 | غير محلولة |

---

## 6. خوارزمية الاستيراد والدمج

### 6.1 الأمر

```
php artisan persons:import --path=<مجلد الملفات> [--dry-run] [--memory=512M]
```

- `--path`: مجلد فيه الملفات الثلاثة (تُعرَّف بنمط الاسم: الأساسي `المحافظات*`، النثرية `يتقاضى*`، القيادة `هيئة قيادة*`، وتُمرَّر أسماؤها صراحة بـ `--main= --allowance= --leadership=` إن اختلفت). ملف ناقص ← خطأ قبل أي قراءة.
- `--dry-run`: يحسب كل شيء ويطبع التقرير دون أي كتابة (6.13).
- الأمر يعمل **محلياً فقط** (CLAUDE.md القسم 1)، ويرفض التشغيل إذا `APP_ENV=production`.
- مخرجاته (الجدول والـ logs) أرقام فقط، بلا أسماء ولا هويات ولا جوالات.
- يمنع تشغيلين متزامنين بقفل (`Cache::lock('persons-import')`).

البنية: `app/Services/Import/` فيها `ImportCommandService` (التنسيق)، `SheetReader` (OpenSpout)، `HeaderDetector`، `RowMapper` (لكل مصدر)، `MergeEngine` (القواعد)، `ImportState` (الخرائط بالذاكرة)، `PersonWriter` (واجهة، تنفيذان: `DatabasePersonWriter` و`NullPersonWriter`)، `ImportReport`.

### 6.2 المصادر والأسبقية

| الترتيب | المصدر (`RoleSource`) | الملف | حجمه | سبب الترتيب |
|---|---|---|---|---|
| 1 | `main` | الملف الأساسي (8-7-2023) | شيت واحد، 97,443 سجلاً | الأحدث، وينشئ القيم المرجعية |
| 2 | `allowance` | كشف النثرية وأمناء السر | شيت واحد، 17,084 سجلاً | يملأ الفراغات ويضيف 471 شخصاً |
| 3 | `leadership` | هيئة القيادة (24-5-2023) | 21 شيتاً (`كلي` + 20 شيت لجنة) | الأقدم؛ مصدر الجنس الوحيد؛ يضيف 12 شخصاً |

داخل ملف القيادة: شيت `كلي` أولاً، ثم شيتات اللجان بترتيبها بالملف. الملفات تُعالَج **متتابعة بالكامل** (لا تداخل) لأن أسبقية القيمة تعتمد على من سبق.

القاعدة: **القيمة الموجودة لا تتغير**. من سبق يملك الحقل.

### 6.3 اكتشاف العناوين (لكل شيت)

`HeaderDetector::detect(iterable $firstRows, RoleSource $source): SheetLayout`

1. **صف العناوين:** اقرأ أول 5 صفوف. صف العناوين هو أول صف يطابق فيه **عمودان على الأقل** من مرادفات العناوين المعروفة (بعد `forSearch`)، ويكون العمود `الاسم` (أو `الاسم رباعي`) من بينها. الصف قد يكون 1 إلى 3 (الخمسة هامش أمان). إذا لم يوجد ← الشيت مرفوض، ويُسجَّل خطأ بتقرير التشغيل ويتوقف الأمر (لا استيراد جزئي صامت).
2. **صف العنوان العلوي:** أي صف قبل صف العناوين فيه خلية واحدة غير فارغة (عنوان اللجنة بشيتات القيادة) يُتخطى. **نصه يُحفظ** كاحتياط لاسم اللجنة (6.8).
3. **مرادفات الأعمدة** (مطابقة على `forSearch(header)`):

| الحقل المنطقي | مرادفات |
|---|---|
| `name` | الاسم، الاسم رباعي، الاسم الرباعي، اسم |
| `national_id` | الهوية، رقم الهوية |
| `phone_primary` | رقم جوال اساسي، الجوال، جوال، رقم الجوال |
| `phone_secondary` | رقم جوال تيار |
| `task` | المهمة، المهمة التنظيمية |
| `org_title` | المسمى التنظيمي |
| `region` | المنطقة، المنطقة التنظيمية |
| `sector` | القاطع |
| `governorate` | المحافظة |
| `status` | الحالة |
| `gender` | الجنس |
| `committee` | اللجنة |
| `seq` | م (يُتجاهل، ويبقى بـ `raw_data`) |

4. **عمود الجوال بعنوان خاطئ «رقم الوطنية»** (13 شيت قيادة): القاعدة بالعنوان: إذا وُجد عمود `الهوية` **و**عمود `رقم الوطنية` في نفس الشيت ← `رقم الوطنية` = `phone_primary`. إذا وُجد `رقم الوطنية` وحده ← يُحسم بالمحتوى (الفقرة 6).
5. **أعمدة بلا عنوان** (شيتان جوال، وعمود اللجنة بملف النثرية): تُحسم **بالمحتوى** (الفقرة 6).
6. **التصنيف بالمحتوى** `ColumnContentClassifier`: يأخذ أول 200 خلية غير فارغة من العمود:
   - ≥ 80% تطابق نمط جوال (بعد `PhoneNormalizer`) ← `phone_primary`.
   - ≥ 80% أرقام بطول 9 ← `national_id`.
   - ≥ 80% نص غير رقمي، وللعمود بلا عنوان في ملف النثرية ← `committee`.
   - غير ذلك ← يُتجاهل ويُسجَّل تحذير بالتقرير (اسم الشيت ورقم العمود).
   - إذا تنازع تصنيفان على نفس الحقل المنطقي ← الأول من اليمين (الأقرب لعمود الاسم) ويُحذَّر.
7. **تكرار `المسمى التنظيمي`:** أول ظهور ← `org_title`، الثاني ← `org_title_2`. القيمتان تتحولان إلى **دورين** (6.8). لا يضيع شيء.
8. **عمود `الحالة`:** القيمة `تم التحقق` ← `is_verified = 1`، وغير ذلك 0.
9. **نتيجة الاكتشاف** تُطبع بالتقرير: لكل شيت، اسمه، ورقم صف العناوين، والأعمدة المحلولة بالعنوان والمحلولة بالمحتوى (أرقام وأسماء حقول فقط).
10. **شيت بلا بيانات** بعد صف العناوين ← يُتخطى بتحذير.

اختبارات الاكتشاف تعمل على ملفات xlsx وهمية تُبنى بالاختبار (صف عنوان علوي، عناوين بالصف 2 و3، «رقم الوطنية» مع «الهوية»، جوال بلا عنوان، `المسمى التنظيمي` مرتين، عمود لجنة بلا عنوان).

### 6.4 القراءة والكتابة

- **القراءة:** `OpenSpout\Reader\XLSX\Reader` بالبث (صفاً صفاً، ذاكرة ثابتة). تُفعَّل `shouldPreserveEmptyRows(false)`. أرقام الصفوف هي أرقام إكسيل الحقيقية.
- **الدفعات:** كل 1000 صف مقروء تُعالَج كدفعة واحدة: `MergeEngine::processBatch(array $rows)` تعمل بالكامل على خرائط الذاكرة ثم تُسلّم النتيجة لـ `PersonWriter::flush()`.
- **الكتابة:** `flush` تنفّذ داخل **transaction واحدة لكل دفعة**:
  1. `upsert` الأشخاص الجدد (`INSERT ... ON DUPLICATE KEY UPDATE`) بدفعات 1000 على `national_id`. الأشخاص بلا هوية (`national_id` NULL) يُدخلون `INSERT` عادياً (UNIQUE لا يطابق NULL)، ثم تُقرأ معرّفاتهم بالأخذ بـ `lastInsertId` المتتابع داخل نفس الـ transaction، أو بإعادة قراءة الحزمة بـ `WHERE id BETWEEN`.
  2. `UPDATE` الأشخاص المعدّلين (ملء الفراغات) بـ `upsert` على `id` (قائمة أعمدة الملء فقط).
  3. `upsert` الأدوار على `uq_person_roles_unique`.
  4. `upsert` `source_records` على `uq_source_records_position`.
  5. `insert ... on duplicate key update id=id` للمراجعات على `uq_data_reviews_key`.
- **ممنوع الاستعلام داخل اللوب.** كل خرائط البحث تُحمَّل مسبقاً (6.5).
- **الذاكرة:** تقدير ≈ 100K شخص × ≈ 1KB = 100MB في خريطة الهويات. لذلك الأمر يرفع `memory_limit` إلى 512MB. الصفوف المقروءة لا تُخزَّن بعد معالجة دفعتها.
- **البيانات الخام لا تدخل Logs أبداً.** `raw_data` فقط بقاعدة البيانات.

### 6.5 تهيئة الحالة (`ImportState`) قبل القراءة

استعلامات التحميل المسبق (تُنفَّذ **مرة واحدة** في بداية التشغيل):

| الخريطة | المصدر | المفتاح ← القيمة |
|---|---|---|
| `personsByNationalId` | `persons` بما فيها المحذوفة soft: أعمدة الدمج فقط (ليس `*`) | `national_id` ← بنية صغيرة (id، search_name_key، الحقول القابلة للملء، flags، deleted) |
| `personsWithoutId` | `persons WHERE national_id IS NULL` | `search_name`+`|`+`phone_primary` ← id |
| `sourceByPosition` | `source_records` | `(source, sheet, row_number)` ← `(id, row_hash, person_id)` |
| `sourceByHash` | `source_records` | `row_hash` ← `person_id` |
| `lookupNames` | الجداول المرجعية الخمسة | حسب 5.5 |
| `aliases` | `lookup_aliases` | `(type, scope_id, alias_normalized)` ← `target_id` |
| `existingRoles` | `person_roles` | مفتاح الدور ← `true` |
| `existingReviewKeys` | `data_reviews.review_key` | مجموعة |

### 6.6 القيم المرجعية: إنشاء أم ربط

| المصدر | قيمة غير محلولة |
|---|---|
| `main` | **تُنشأ** قيمة مرجعية جديدة (`name = forDisplay(raw)`) ضمن أبيها. هكذا تُبنى المحافظات والقواطع والمناطق والمهام من الملف الأساسي |
| `allowance`، `leadership` | الحقل يبقى `NULL`، وتُنشأ مراجعة `lookup_unresolved` (الحقل والقيمة الأصلية). لا تُنشأ قيم جديدة. **استثناء:** `committee` تُنشأ من ملف القيادة (19 لجنة) ومن أسماء شيتاته |

- الأسماء البديلة الحقيقية تبقى في CSV محلي خارج المستودع يُمرَّر بـ `--aliases=CSV` (الأعمدة `type,governorate,alias,target`)، أما `database/seeders/data/lookup_aliases.php` فيحمل مثالاً بأسماء مخترعة فقط، مع بقاء المستودع بلا أي اسم مكان حقيقي (يفحصه `scripts/check-sensitive-data.php`)؛ هذان المصدران معاً تُحَل **بالاسم** أثناء التشغيل نفسه ضد كل القيم المعروفة بما فيها المنشأة بالدفعات السابقة، فتعمل على قاعدة فارغة وفي `--dry-run`؛ وتُحفظ في `lookup_aliases` بنهاية التشغيل الفعلي بلا استبدال لصف أضافه الأدمن (الذي يعلو دائماً). في الملفين غير الأساسيين فقط: قاطع لم يُحل يُجرَّب بصيغة «النص + اسم محافظته» ثم بتجاهل «ال» أول كل كلمة، داخل نفس الأب وبمرشح وحيد فقط؛ والمنطقة تُبحث داخل قاطع الشخص إن لم يُحل قاطع الصف مع تطابق المحافظة.
- القيم المنشأة أثناء الدفعة تُضاف للخريطة فوراً لتُستخدم بالصفوف التالية، وتُكتب بـ `upsert` على `uq_*_name` بنهاية الدفعة قبل الأشخاص (لأخذ معرّفاتها).
- بعد انتهاء الاستيراد: `Cache::forget` لخرائط المراجع (بعد commit).

### 6.7 قاعدة «الملء فقط» (Fill-only-blanks)

`MergeEngine::mergeInto(PersonState $existing, MappedRow $incoming)` لكل حقل:

| حالة الحقل الحالي | الوارد | الفعل |
|---|---|---|
| فارغ (`NULL` أو `''`) | له قيمة | **يُملأ**، ويُسجَّل مصدر الملء بإحصاءات التشغيل |
| له قيمة | فارغ | لا شيء |
| له قيمة | نفس القيمة (بعد التطبيع) | لا شيء |
| له قيمة | قيمة مختلفة | **لا يتغير الحقل**، ومراجعة من النوع المناسب بالقيمتين والمصدرين |

الحقول وطريقة المقارنة:

| الحقل | المقارنة | نوع المراجعة عند الاختلاف |
|---|---|---|
| `full_name` | `nameKey(a) = nameKey(b)`، حيث `nameKey` = `forSearch` مرتبة كلماتها أبجدياً ومحذوفة مسافاتها | `name_conflict` |
| `governorate_id` | المعرّف | `governorate_conflict` |
| `sector_id` | المعرّف | `sector_conflict` |
| `region_id` | المعرّف | `region_conflict` |
| `org_task_id` | لا مراجعة: المهام الإضافية تذهب للأدوار | (لا شيء، الدور يُضاف) |
| `phone_primary` | القيمة المطبّعة | انظر أدناه |
| `phone_secondary` | القيمة المطبّعة | انظر أدناه |
| `gender` | القيمة (قيادة فقط) | `gender_conflict` |
| `is_verified` | `OR`: إذا أي ملف قال «تم التحقق» تصير 1 | لا مراجعة |

**قاعدة الجوال:** الرقم الوارد (`p`) مقابل `phone_primary` و`phone_secondary` الحاليين:
- `p` يساوي أحدهما ← لا شيء.
- `phone_primary` فارغ ← يُملأ.
- وإلا `phone_secondary` فارغ ← **يُملأ** (رقم إضافي حقيقي، ليس تعارضاً).
- وإلا ← `phone_conflict` (مع `field = phone_primary`).

**قاعدة الاسم لتعارض ملفين (نفس الهوية):** الاسم الحالي يبقى، والسجل الوارد **يُدمج رغم ذلك** (الأدوار والعلامات والملء)، وتُنشأ مراجعة `name_conflict`. السبب: الهوية هي المفتاح المعتمد والتعارض بالاسم قد يكون إملاءً (60% من الفروقات إملائية)، والمراجع يقرر. (عكس التكرار داخل نفس الملف، 6.9.)

### 6.8 الأدوار والعلامات والجنس

لكل صف مصدر (غير مرفوض) تُبنى **أدوار** بمفتاح `(person_id, source, title_normalized, committee_key)`:

| المصدر | الأدوار الناتجة |
|---|---|
| `main` | دور من عمود `task` (إن وُجد) |
| `allowance` | دور من `task` (المهمة التنظيمية)، وإن وُجد عمود اللجنة بلا عنوان ← `committee_id` على نفس الدور (أو دور لجنة بلا مسمى إن لم توجد مهمة) |
| `leadership` | دور من `org_title`، ودور من `org_title_2` إن وُجد، وكل دور يحمل `committee_id` (من عمود اللجنة، وإلا من اسم الشيت لشيتات اللجان، وإلا من نص صف العنوان العلوي). شيت `كلي` بلا لجنة محددة يعطي أدواراً بلا لجنة. والاسم المدرج محلياً في `IMPORT_NOT_COMMITTEES` (شيت أو قيمة لجنة ليست لجنة) يعطي أدواراً بلا لجنة كذلك |

- `title` = `forDisplay(raw)`، `title_normalized` = `forSearch(raw)`. إذا `title` فارغ والدور له لجنة ← `title = ''`.
- `org_task_id` بالدور = حل `task` بالقيم المرجعية إن نجح (وإلا NULL ولا تُنشأ قيمة إلا من `main`).
- الدور المكرر (نفس المفتاح) لا يُضاف (upsert لا يغيّر).

**العلامات:**
- `is_leadership = 1` لكل شخص ظهر بأي شيت من ملف القيادة (يُحسم الدمج عند المطابقة بالهوية).
- `in_allowance_list = 1` لكل شخص ظهر بملف النثرية.
- العلامتان لا تعودان 0 بإعادة التشغيل أبداً (OR فقط). إعادة الضبط يدوية من الأدمن.

**`persons.org_task_id`** = مهمة الشخص الأساسية = مهمة `main` إن وُجدت، وإلا أول مهمة محلولة بالترتيب `allowance` ثم `leadership` (تُملأ بقاعدة الملء فقط). **الجنس** يُملأ من ملف القيادة فقط، بقيم الملف `ذكر`/`أنثى`/`m`/`f` (مرادفات بجدول داخل `RowMapper`)، وقيمة غير معروفة ← NULL مع تحذير.

### 6.9 الهويات: مكررة وغلط ومفقودة

كل صف يمر بـ `NationalId::inspect()` أولاً، والهوية هي مفتاح المطابقة بالترتيب:

**أ) صف بهوية بطول 9 (`valid` أو `invalid_checksum`):**

1. ابحث بـ `personsByNationalId[national_id]`.
2. **غير موجود** ← شخص جديد (`source = import`). إذا `invalid_checksum` ← مراجعة `invalid_id`.
3. **موجود، ومصدره ملف مختلف** (ملف لاحق) ← دمج بقواعد 6.7 (يشمل `name_conflict` إن اختلف الاسم).
4. **موجود من نفس الملف (تكرار داخلي):**
   - الاسم نفسه (`nameKey` متساوٍ) ← **دمج** (ملء، أدوار، علامات) و`outcome = merged` ويُعدّ ضمن `duplicate_id_groups` مرة لكل هوية.
   - اسم مختلف ← **السجل الأول يبقى كما هو، والثاني لا يُدمج**: لا أدوار ولا علامات ولا ملء. يُسجَّل بـ `source_records` (`outcome = duplicate_not_merged`، `person_id` = صاحب الهوية) وتُنشأ مراجعة `duplicate_id_different_name`. المراجع قد يقرر إنشاء شخص جديد يدوياً.

**ب) صف بهوية `invalid_format` (طول غير 9، `#VALUE!`، نص):**

- `national_id = NULL`، و`national_id_raw` تحمل القيمة المنظّفة، و`id_status = invalid_format`.
- مراجعة `invalid_id` (`incoming_value` = القيمة الأصلية).
- الصف **يُنشئ شخصاً** (لا يُرفض) لأن الشخص حقيقي، وتُطابَق المرة التالية كما في (د).

**ج) صف بلا هوية (`missing`):** مثل (ب) مع مراجعة `missing_id`.

**د) مطابقة الصفوف بلا هوية صالحة (`national_id` فارغ)**، بالترتيب:

1. **إعادة التشغيل:** مطابقة الموضع `(source, sheet, row_number)` في `sourceByPosition` ← `person_id` المسجَّل، (6.10).
2. مطابقة الـ hash `sourceByHash[row_hash]` ← `person_id` (الصف انتقل مكانه).
3. مطابقة تقريبية **صارمة**: `search_name` **و**`phone_primary` كلاهما غير فارغ ومتساويان مع شخص بلا هوية موجود (`personsWithoutId`). **لا مطابقة بالاسم وحده أبداً** (أسماء رباعية متشابهة كثيرة بين أناس مختلفين).
4. غير ذلك ← شخص جديد.

**هـ) تغيّرت حالة هوية شخص:** إذا ظهر لشخص بلا هوية (`national_id NULL`) صف بهوية صحيحة وبنفس موضع المصدر (1 بـ د) ← تُملأ الهوية (`national_id`، `id_status`، وتُصفَّر `national_id_raw`)، بشرط ألا تكون الهوية مملوكة لشخص آخر (وإلا مراجعة `invalid_id`).

### 6.10 التتبع ومنع تكرار المعالجة (`source_records`)

- **الموضع:** `(source, sheet_name, row_number)` فريد.
- **`row_hash`** = `sha256( source | sheet_name | القيم الخام المنظّفة الخفيفة لكل الأعمدة المعروفة بترتيب ثابت بفاصل \x1F )`. المقصود: يتغير إذا تغيّر محتوى الصف، ولا يتأثر برقم السطر.
- **منطق إعادة التشغيل لكل صف:**

| الحالة | الفعل |
|---|---|
| الموضع موجود و`row_hash` نفسه | **تخطّي**: `outcome = unchanged`، يُعدّ في `rows_skipped_unchanged`، لا يمس الأشخاص. تُحدَّث فقط `import_run_id` |
| الموضع موجود و`row_hash` مختلف | معالجة كاملة (6.7-6.9)، على `person_id` المسجَّل إن لم تكن هوية |
| الموضع غير موجود و`row_hash` موجود بموضع آخر | الصف انتقل: يُحدَّث الموضع، ولا يُعاد الدمج إن كان `person_id` موجوداً ومطابقاً |
| غير موجود | معالجة جديدة |

- نتيجة: إعادة تشغيل بنفس الملفات ← `persons_created = 0`، `reviews_created = 0`، وكل الصفوف `unchanged`.
- `raw_data` يحوي كل خلايا الصف بعناوينها (والأعمدة بلا عنوان `col_<n>`) بالأسماء الأصلية، بما فيها الجوالات الغلط والهويات الغلط والقيم الخام.
- لا يُخزَّن ملف الإكسيل نفسه.

### 6.11 المراجعات (`data_reviews`)

- كل مراجعة لها `review_key = sha1(type|person_id_or_0|source|sheet|row_number|field|incoming_value)`، فتتكرر مرة واحدة فقط مهما أُعيد التشغيل.
- مراجعة `resolved`/`dismissed` لا تُعاد فتحها (مفتاحها موجود).
- القيم الأطول من 500 حرف تُقتطع بنهايتها.
- **قرار الجوالات الغلط:** لا تُنشأ لها مراجعات (5.4).
- المراجع بالشاشة يقدر: «إبقاء الحالي»، «استخدام الوارد» (يطبّق الحقل على الشخص عبر `PersonService` فيُسجَّل بالتدقيق)، «تعديل يدوي»، «تجاهل».

### 6.12 سجل التشغيل (`import_runs`)

يُنشأ صف بالبداية (`running`، `files`، `started_at`)، وتُحدَّث العدادات بعد كل دفعة ناجحة، وفي النهاية `completed` + `finished_at`. عند استثناء ← `failed` + `error_message` (بلا بيانات شخصية: رقم الدفعة والشيت فقط). الدفعات المكتملة قبل الفشل تبقى (آمنة لإعادة التشغيل بفضل 6.10).

| العداد | التعريف |
|---|---|
| `rows_read` | كل الصفوف غير الفارغة بعد صف العناوين |
| `rows_rejected` | صف بلا اسم (والاسم إلزامي لإنشاء شخص) |
| `persons_created` | أشخاص جدد |
| `persons_merged` | صفوف انضمت لشخص موجود |
| `duplicate_id_groups` | عدد الهويات المكررة داخل نفس الملف |
| `invalid_ids` | صفوف `invalid_checksum` + `invalid_format` |
| `missing_ids` | صفوف بلا هوية |
| `phones_discarded` | خلية جوال لها قيمة وطلعت `null` |
| `lookups_created` | |
| `reviews_created` | |

### 6.13 `--dry-run`

**القرار:** تشغيل المحرك الحقيقي كاملاً بخرائط الذاكرة مع `NullPersonWriter` الذي لا يكتب شيئاً. لا transaction ولا rollback.

- قراءة قاعدة البيانات مسموحة (تحميل 6.5) وكتابتها ممنوعة: لا `import_runs`، ولا `source_records`، ولا قيم مرجعية، ولا كاش.
- القيم المرجعية الجديدة تُمنح معرّفات مؤقتة سالبة في الذاكرة.
- هذا يعني أن نفس الكود ونفس القرارات يعملان، فلا فرق بين تقرير التجريب والتشغيل الفعلي.
- على قاعدة فارغة يعطي `--dry-run` التقرير الكامل المتوقع. وعلى قاعدة ممتلئة يُظهر `unchanged` كما سيحدث بالفعل.
- **السبب لعدم استخدام rollback:** transaction واحدة بحجم 100 ألف صف تضغط على الـ undo log وتقفل الجداول طويلاً، ولا تعطي ما لا يعطيه الأسلوب بالذاكرة.

التقرير المطبوع (أرقام فقط):

```
الملف/الشيت | الصفوف | أنشئ | مدموج | مرفوض
...
الأشخاص (متوقع) | ...
تعارض أسماء (name_conflict) | ...
تعارض محافظات | ...
هويات مكررة (مجموعات) | ...
هويات غير صالحة | ...
جوالات مهمَلة | ...
قيم مرجعية منشأة | ...
شيتات بتحذيرات اكتشاف | ...
اللجنة المكتشفة لكل شيت قيادة (اسم اللجنة فقط) | ...
```

مع `--format=json` لاختبارها آلياً.

### 6.14 الأهداف الإجمالية للتحقق

تشغيل `--dry-run` على الملفات الحقيقية محلياً يجب أن يعطي (الخطة 3 و17). الأرقام تقريبية لأنها من تحليل أولي:

| المقياس | الهدف | التسامح |
|---|---|---|
| الأشخاص | ≈ 97,916 | ± 0.1% (± 100). الفروق الممكنة: الصفوف بلا هوية، والتكرارات |
| أشخاص من الملف الأساسي | 97,443 مطروحاً منها صفوف الهوية المكررة المدمجة (انظر القسم 11، البند 3) | |
| أشخاص أضافهم ملف النثرية | ≈ 471 | ± 1% |
| أشخاص أضافهم ملف القيادة | ≈ 12 | ± 2 |
| `name_conflict` (نثرية مقابل أساسي) | ≈ 1,789 | ± 3% |
| `governorate_conflict` | من 11 إلى 20 | يُثبَّت عند أول dry-run |
| مجموعات الهوية المكررة بالملف الأساسي | 3 | بالضبط |
| الهويات غير الصالحة | ≈ 220 | ± 15 |
| قيم `org_tasks` | 612 (بعد الأسماء البديلة) | بالضبط |
| `governorates` | 5 | بالضبط |
| `sectors` | ≈ 18 | |
| `regions` | ≈ 98 | |
| `committees` | 19 | |
| إعادة التشغيل المباشرة | `persons_created = 0`، `reviews_created = 0` | بالضبط |

بعد التشغيل الفعلي: فحص 20 شخصاً عشوائياً مقابل الإكسيل (يدوياً، دون كتابة أي بيانات في وثيقة أو commit).

---

## 7. أنماط الاستعلام والفهارس

القواعد العامة (CLAUDE.md القسم 4): أعمدة صريحة (ممنوع `SELECT *`)، لا استعلام داخل لوب، حد الصفحة 100، `deleted_at IS NULL` على كل استعلام لجداول soft delete (يضيفه `SoftDeletes` تلقائياً).

**قاعدة اختبار EXPLAIN** (`tests/Feature/Explain/*`، على MySQL حقيقي بقاعدة 100 ألف شخص + 20 ألف دراسة): يفشل الاختبار إذا ظهر `type = ALL` لأي جدول بالاستعلام، أو كان `key` مختلفاً عن المتوقع. أنواع الوصول المقبولة: `const`، `eq_ref`، `ref`، `range`، `fulltext`، `index_merge`، و`index` فقط في الحالتين: (أ) `ORDER BY full_name LIMIT n` بلا فلتر (الـ optimizer يمشي على `idx_persons_full_name` ويتوقف عند الحد)، (ب) `COUNT(*)` أو تجميعات التقارير المغطاة بالكامل (`Using index`). **الاستثناء الوحيد من منع المسح الكامل:** بحث الاسم عندما **كل** كلماته أقل من 3 أحرف (7.3).

### 7.1 جدول الأنماط

| # | الاستعلام | شكل SQL | الفهرس المتوقع (`key`) | المتوقع بـ EXPLAIN |
|---|---|---|---|---|
| Q1 | بالهوية | `SELECT <cols> FROM persons WHERE national_id = ?` | `uq_persons_national_id` | `type=const`, `rows=1` |
| Q2a | بالجوال (كامل 10 أرقام) | `SELECT id FROM persons WHERE phone_primary = ? UNION SELECT id FROM persons WHERE phone_secondary = ?` | `idx_persons_phone_primary`، `idx_persons_phone_secondary` | `type=ref` لكل فرع |
| Q2b | بالجوال (بادئة 3-8 أرقام تبدأ بـ 05) | نفس Q2a مع `LIKE '05912%'` (بادئة فقط، بلا `%` في أولها) | نفس الفهرسين | `type=range` |
| Q3 | بالاسم | 7.3 | `ft_persons_names` | `type=fulltext`; `Using where` مقبول؛ `Using filesort` مقبول **فقط** على هذا المسار |
| Q4 | فلتر الهيكل | `WHERE governorate_id = ? [AND sector_id = ? [AND region_id = ?]]` | `idx_persons_structure` | `type=ref`، `key_len` يكبر بقدر الأعمدة المستخدمة |
| Q5a | فلتر المهمة | `WHERE org_task_id = ?` | `idx_persons_org_task` | `type=ref` |
| Q5b | فلتر القوائم | `WHERE is_leadership = 1` / `in_allowance_list = 1` | `idx_persons_is_leadership` / `idx_persons_in_allowance` | `type=ref` |
| Q5c | هويات تحتاج مراجعة | `WHERE id_status IN ('invalid_checksum','invalid_format','missing')` | `idx_persons_id_status` | `type=range` |
| Q5d | فلتر اللجنة | `WHERE id IN (SELECT person_id FROM person_roles WHERE committee_id = ?)` | `idx_person_roles_committee` ثم PK | `type=ref` على الأدوار، ثم `eq_ref`/`range` على PK |
| Q5e | عنده دراسة بحالة | `WHERE id IN (SELECT person_id FROM case_studies WHERE status = ?)` | `idx_case_studies_status_created` | `type=ref` على `status` |
| Q5f | `is_verified` أو `gender` أو `source` | شرط **ثانوي فقط** مع فلتر آخر مفهرس أو بحث. وحده يُرفض 422 برسالة عربية (القسم 11، بند 20) | يقود فلتر آخر | لا `ALL`؛ لا يُختبر وحده لأنه مرفوض |
| Q6 | الترتيب | `ORDER BY full_name, id` أو `national_id, id` أو `id` | `idx_persons_full_name`، `uq_persons_national_id`، PK | بلا فلتر: لا `Using filesort`. مع فلتر مفهرس آخر: `Using filesort` على الصفوف المطابقة فقط |
| Q7a | الصفحة: الـ IDs (deferred join) | `SELECT id FROM persons WHERE <filters> ORDER BY <sort> LIMIT ? OFFSET ?` | حسب الفلتر والترتيب | لا `ALL` |
| Q7b | الصفحة: الصفوف | `SELECT <cols> FROM persons WHERE id IN (?, ?, ...)` (ثم إعادة ترتيبها بـ PHP حسب ترتيب الـ IDs) | `PRIMARY` | `type=range`، `rows ≤ 100` |
| Q7c | العدد الكلي | `SELECT COUNT(*) FROM persons WHERE <نفس الفلاتر>` | حسب الفلتر؛ بلا فلتر: أصغر فهرس ثانوي | `type=ref`/`range`، أو `index` + `Using index` بلا فلتر |
| Q8 | دراسة برقم الصادر | `WHERE outgoing_number = ? AND outgoing_year = ?`. السنة إن لم تُحدَّد = السنة الحالية بتوقيت العمل (لا بحث عبر كل السنوات). نفس القاعدة لفلتر رقم الصادر في قائمة الدراسات | `uq_case_studies_outgoing` | `type=const` دائماً |
| Q9a | الكتب السابقة | `WHERE person_id = ? AND id < ? AND deleted_at IS NULL ORDER BY letter_date DESC, id DESC LIMIT 50` | `idx_case_studies_person_status` (بادئة `person_id`) | `type=ref`؛ `Using filesort` على صفوف شخص واحد مقبول |
| Q9b | تنبيه دراسة قيد الانتظار | `WHERE person_id = ? AND status = 'pending'` | `idx_case_studies_person_status` | `type=ref`, `key_len` يغطي العمودين |
| Q10a | قائمة قيد الانتظار (الأقدم أولاً، SRS FR-APR-06) | `WHERE status = 'pending' ORDER BY created_at ASC, id ASC LIMIT ?` | `idx_case_studies_status_created` | `type=ref`، بلا `Using filesort` |
| Q10b | القائمة مع المحافظة | `WHERE governorate_id = ? AND status = ? [AND letter_date BETWEEN ? AND ?] ORDER BY letter_date DESC` | `idx_case_studies_gov_status_date` | `type=range`/`ref`، بلا `filesort` |
| Q10c | القائمة حسب المُنشئ | `WHERE created_by = ? ORDER BY created_at DESC` | `idx_case_studies_created_by` | `type=ref` |
| Q10d | القائمة بالفترة وحدها (بلا محافظة/حالة) | `WHERE letter_date BETWEEN ? AND ? ORDER BY letter_date DESC, id DESC` | `idx_case_studies_letter_date` | `type=range`. الترتيب في قائمة الدراسات من القائمة المسموحة: `letter_date` و`id` فقط |
| Q10e | القائمة بالفترة على لحظة الإنشاء أو الصرف أو الرفض (روابط بطاقات اللوحة: «الفترة حسب») | `WHERE disbursed_at >= ? AND disbursed_at < ?` (أو `created_at`، أو `rejected_at`) بحدود اليوم بتوقيت العمل | `idx_case_studies_disbursed_at` أو `idx_case_studies_created_at` أو `idx_case_studies_rejected_at` | `type=range`. نفس القاعدة في قائمة الحالات الإنسانية على `idx_external_cases_disbursed_at` و`idx_external_cases_rejected_at`. فلتر «بحاجة مراجعة» في قائمة الهيكل: `id IN (SELECT person_id FROM data_reviews WHERE status='open')` على `idx_data_reviews_status_type` |
| Q11a | تقرير الصرف حسب الفترة | `SELECT currency, COUNT(*), SUM(amount) FROM case_studies WHERE disbursed_at BETWEEN ? AND ? GROUP BY currency` | `idx_case_studies_disbursed_at` | `type=range` |
| Q11b | تقرير حسب المحافظة والحالة والفترة | `... WHERE governorate_id = ? AND status = ? AND letter_date BETWEEN ? AND ? GROUP BY currency` | `idx_case_studies_gov_status_date` | `type=range` |
| Q11d | المرفوض هذا الشهر (اللوحة) وتقرير الدراسات بالفترة وحدها | `... WHERE rejected_at BETWEEN ? AND ? GROUP BY currency` / `... WHERE letter_date BETWEEN ? AND ? GROUP BY status, currency` | `idx_case_studies_rejected_at` / `idx_case_studies_letter_date` | `type=range` |
| Q11c | عدد الأشخاص حسب المحافظة/القاطع/المنطقة | `SELECT governorate_id, sector_id, region_id, COUNT(*) FROM persons GROUP BY governorate_id, sector_id, region_id` | `idx_persons_structure` | `type=index`، `Using index` (يعمل بـ Job الخلفية) |
| Q12 | مراجعة البيانات | `WHERE status = 'open' [AND type = ?] ORDER BY id LIMIT ?` | `idx_data_reviews_status_type` | `type=ref` |
| Q13 | أدوار شخص | `WHERE person_id = ?` | `uq_person_roles_unique` (بادئة) | `type=ref` |
| Q14 | سجل تعديلات شخص | `WHERE subject_type = ? AND subject_id = ? ORDER BY id DESC` | `activity_log (subject_type, subject_id)` | `type=ref` |
| Q15 | مصادر شخص | `WHERE person_id = ?` | `idx_source_records_person` | `type=ref` |
| Q16 | الأسماء البديلة | `WHERE type = ? AND scope_id = ? AND alias_normalized = ?` | `uq_lookup_aliases_scope` | `type=const` |
| Q17 | شاشة التدقيق | `WHERE created_at BETWEEN ? AND ? [AND log_name = ? [AND event = ?]] [AND causer_id = ?] ORDER BY id DESC LIMIT ?` (الفترة دائماً مطبّقة؛ «نوع العملية» = `log_name` + `event`) | `activity_log (log_name, created_at)`، `causer_id`، `created_at` | `type=range`/`ref`، بلا `ALL` |
| Q18 | أدوار عدة أشخاص دفعة واحدة (صفة أسطر المراسلة، حتى 200) | `WHERE person_id IN (…) ORDER BY person_id, id` | `uq_person_roles_unique` (بادئة) | `type=range`/`ref`، بلا `ALL` |
| Q19 | أسطر مراسلة واحدة لصفحتها وحفظها (FR-LTR-12) | `correspondence_case_studies LEFT JOIN case_studies LEFT JOIN persons WHERE correspondence_id = ? ORDER BY id` (الحفظ بـ `FOR UPDATE OF` لأسطر المراسلة وحدها) | `uq_correspondence_case_studies_pair` ثم PK | `type=ref`/`eq_ref` |
| Q20 | أيّ مراسلات الصفحة لها دراسات (رابط «تعديل وطباعة») | `SELECT DISTINCT correspondence_id FROM correspondence_case_studies WHERE correspondence_id IN (…)` | `uq_correspondence_case_studies_pair` | `type=range`/`index`، `Using index` |
| Q21 | فحص الكشوفات: خطوة على سجل الهيكل (مع المحذوفين) | `SELECT id, search_name, other_names, national_id_raw, deleted_at FROM persons WHERE id > ? ORDER BY id LIMIT 5000` | `PRIMARY` | `type=range` |
| Q22 | فحص الكشوفات: خطوة على أشخاص الحالات الإنسانية | `SELECT id, national_id, search_name FROM external_persons WHERE id > ? AND deleted_at IS NULL ORDER BY id LIMIT 5000` | `PRIMARY` | `type=range` |
| Q23 | فحص الكشوفات: أشخاص بالهوية (دفعات 1000، مع المحذوفين) | `SELECT <cols> FROM persons WHERE national_id IN (?, ...)` | `uq_persons_national_id` | `type=range` |
| Q24 | فحص الكشوفات: أشخاص بالمعرّف | `SELECT <cols> FROM persons WHERE id IN (?, ...)` | `PRIMARY` | `type=range` |
| Q25 | فحص الكشوفات: أشخاص الحالات الإنسانية بالهوية | `SELECT <cols> FROM external_persons WHERE national_id IN (?, ...)` | `uq_external_persons_national_id` | `type=range` |
| Q26 | فحص الكشوفات: أشخاص الحالات الإنسانية بالمعرّف | `SELECT <cols> FROM external_persons WHERE id IN (?, ...)` | `PRIMARY` | `type=range` |
| Q27 | فحص الكشوفات: دراسات أشخاص (كل الحالات) | `SELECT <cols> FROM case_studies WHERE person_id IN (?, ...) AND deleted_at IS NULL` | `idx_case_studies_person_status` | `type=range`/`ref` |
| Q28 | فحص الكشوفات: حالات أشخاص إنسانيين (كل الحالات، وحصر العرض في PHP) | `SELECT <cols> FROM external_cases WHERE external_person_id IN (?, ...) AND deleted_at IS NULL` | `idx_external_cases_person_status` | `type=range`/`ref` |
| Q29 | فحص الكشوفات: كل المستلمين بالاسم والهوية المجمَّدين | `SELECT person_id, <الاسم والهوية من person_snapshot> FROM case_studies WHERE status = 'disbursed' AND deleted_at IS NULL` | `idx_case_studies_status_created` | `type=ref` |
| Q30 | فحص الكشوفات: كل مستلمي الحالات الإنسانية | `SELECT external_person_id, <الحقلان المجمَّدان> FROM external_cases WHERE status = 'disbursed' AND deleted_at IS NULL` | `idx_external_cases_status_letter_date` | `type=ref` |
| Q31 | الكشوفات المحفوظة: قائمة الكشوفات وأعداد صفحتها | `SELECT * FROM saved_lists ORDER BY id DESC LIMIT ?` ثم تجميع `saved_list_rows WHERE saved_list_id IN (...)` | `PRIMARY` و`idx_saved_list_rows_list` | `type=index`/`range`/`ref` |
| Q32 | أسطر كشف بترتيبها (صفحة، ودفعات 500 للتنزيل) | `SELECT * FROM saved_list_rows WHERE saved_list_id = ? [AND id > ?] ORDER BY id LIMIT ?` | `idx_saved_list_rows_list` (مفروض في الدفعات بـ `FORCE INDEX`) | `type=ref`/`range` |
| Q33 | الأسطر المعلقة في كشف | `... WHERE saved_list_id = ? AND wait_reason IS NOT NULL` | `idx_saved_list_rows_waiting` | `type=range` |
| Q34 | الأسطر المختلفة عن الهيكل في كشف | `... WHERE saved_list_id = ? AND diff_fields IS NOT NULL` | `idx_saved_list_rows_list` | `type=ref`/`range` |
| Q35 | هل حُفظت الورقة | `SELECT * FROM saved_list_files WHERE file_sha256 = ? AND sheet_index = ?` | `uq_saved_list_files_sheet` | `type=const` |
| Q36 | هل الاسم مستعمل | `SELECT 1 FROM saved_lists WHERE name_key = ?` | `uq_saved_lists_name` | `type=const` |
| Q37 | محذوفون بالاسم نفسه (دفعات) | `SELECT search_name FROM persons WHERE (deleted_at IS NOT NULL) = 1 AND search_name IN (...)` | `idx_persons_is_deleted` | `type=ref` |
| Q38 | جوالات وبطاقات أشخاص بالمعرّف | `SELECT <cols> FROM persons WHERE id IN (?, ...)` | `PRIMARY` | `type=range` |

**الكشوفات المحفوظة (FR-SL، Q31-Q38، الاختبار `tests/Feature/Explain/SavedListExplainTest.php` لـ Q31-Q37):** البحث داخل الكشف بتسعة أرقام على `national_id`، وإلا بكل كلمة في `search_name`، محصوراً بـ `saved_list_id`. قراءات المطابقة نفسها هي قراءات فحص الكشوفات (Q21-Q30).

**فحص الكشوفات (FR-SC، Q21-Q30، الاختبار `tests/Feature/Explain/SheetCheckExplainTest.php`):** خطوات Q21 تقرأ سجل الهيكل **كله عمداً** بالمفتاح الأساسي (5000 صف للجملة، وهو استثناء من حد الصفحة لأنها ليست صفحة)، والمطابقة كلها (الأسماء والكتابات الأخرى والهوية الخام) تجري في PHP، فلا يدخل اسم من الملف في نص SQL. من `person_snapshot` لا يخرج من القاعدة إلا الاسم والهوية. لا كاش، والقراءات تُعاد مع كل فحص وتنزيل.

### 7.2 صفحة النتائج (التسلسل)

لطلب صفحة واحدة بحد أقصى 100 صف:
1. حساب مفتاح الكاش (القسم 8). إن وُجد: `ids` و`total` من الكاش. وإلا:
2. Q7a (الـ IDs) وQ7c (العدد)، ثم خزّن `{ids, total}` لمدة 5 دقائق.
3. Q7b: الصفوف بالـ PK **دائماً طازجة** (لا تُكاش).
4. أسماء المحافظة والقاطع والمنطقة والمهمة من خرائط الكاش (القسم 8)، بلا JOIN.

الحالة العادية: استعلامان (الصفوف + العدد/الـ IDs من الكاش)، والحالة الباردة 3 استعلامات (Q7a و7b و7c). `preventLazyLoading` يفشّل أي N+1.

### 7.3 قاعدة بحث الاسم (FULLTEXT + LIKE)

**التهيئة:** `innodb_ft_min_token_size = 3` (الافتراضي) لا يُغيَّر ولا يُعاد بناء الفهرس. لا ngram.

الخطوات في `PersonSearchService::buildNameQuery(string $input)`:

1. `normalized = ArabicNormalizer::forSearch($input)`، ثم تقسيم بالمسافة إلى كلمات.
2. تنظيف كل كلمة من رموز FULLTEXT boolean: `+ - > < ( ) ~ * " @` (تُحذف وتُعاد الكلمة).
3. تصنيف الكلمات: **طويلة** (≥ 3 أحرف)، **قصيرة** (< 3).

| الحالة | الشرط المبني |
|---|---|
| كلمة أو أكثر طويلة، وبلا قصيرة | `MATCH(search_name, other_search_names) AGAINST('+كلمة1* +كلمة2*' IN BOOLEAN MODE)` |
| طويلة وقصيرة | الشرط أعلاه **AND** لكل كلمة قصيرة: `(search_name LIKE 'عز%' OR search_name LIKE '% عز%' OR other_search_names LIKE 'عز%' OR other_search_names LIKE '% عز%')` |
| **كلها قصيرة** | `LIKE` فقط لكل كلمة بنفس الصيغة، مع الفلاتر. **هذا هو الاستثناء الوحيد المسموح من منع المسح الكامل** |

- **الجزء الثاني من «ابو» و«عبد ال» (2026-12-22):** الأسماء المخزّنة تدمج «ابو X» في «ابوX» و«عبد الX» في «عبدالX»، فلا يجد `+احمد* +جبر*` اسم «احمد محمد ابو جبر». لذلك تُبنى كل كلمة طويلة في `NameSearchTerms::fromNormalized` مجموعةً: كلمة عادية `w` تصير `+(w* ابوw*)`، وكلمة تبدأ بـ«ال» (أكثر من حرفين) تصير `+(w* عبدw* ابوw*)`، وكلمة تبدأ أصلاً بـ«ابو» أو «عبد» تبقى `+w*` دقيقة. الكلمة القصيرة تقبل أيضاً `ابوw%` و`% ابوw%` في الـ LIKE. مثال: `احمد جبر` → `+(احمد* ابواحمد*) +(جبر* ابوجبر*)`، و`احمد الرحيم` → `+(احمد* ابواحمد*) +(الرحيم* عبدالرحيم* ابوالرحيم*)`. **السبب:** التغيير على جهة الاستعلام فقط، فلا تُعاد كتابة نحو 98 ألف اسم في أعمدة الفهرس (خطر إسقاط الصفوف من FULLTEXT، انظر #385)، ولا يلزم ترحيل. يمر بها كل من بحث الأشخاص وطلبات الانتساب وقائمة الحالات الخارجية، والسقف `search.name_match_cap` كما هو.
- الـ LIKE يستخدم **بادئة الكلمة** (`'عز%'` أو `'% عز%'`) وليس `%عز%`، ليتسق مع سلوك `*` (بدايات الكلمات). تُهرَّب `%` و`_` و`\` في الإدخال.
- قيم FULLTEXT تُمرَّر دائماً كـ binding، لا تُدمج بالنص.
- الكلمة الواحدة الطويلة بعد الدمج (`عبدالرحمن`) تُعامَل كطويلة.
- البحث بالاسم يحتاج **حرفين على الأقل بعد التطبيع** (`forSearch`)، وإلا 422 برسالة عربية، **سواء وُجدت فلاتر أم لا** (تحقق في `PersonSearchRequest`).
- مسار «كل الكلمات قصيرة» (كل كلمة أقل من 3 أحرف) يعمل بـ LIKE مع **أي فلاتر مُعطاة، ولا يُشترط وجود فلتر** (الخطة 11.3 وSRS FR-QRY-02: «عز» يجب أن يعمل)، بشرط حد أدنى حرفين بعد التطبيع. أما فلتر ثانوي وحده (التحقق أو الجنس أو المصدر بلا فلتر آخر ولا استعلام) فيُرفض 422 (القرار 55). اختبار EXPLAIN يوثّق هذا المسار صراحة ويتحقق أنه الوحيد الذي يسمح بـ `ALL`. إن تجاوز قياس M9-01 لهذا المسار 300ms تُعاد دراسته (مثلاً اشتراط فلتر أو تقييد النتائج).
- **الترتيب** مع FULLTEXT: `ORDER BY full_name, id` (لا ترتيب بالصلة). `Using filesort` على المطابقات فقط.
- **سقف المطابقات (#327):** يُقطع حد المطابقات بالاسم عند `search.name_match_cap` (3000 افتراضياً، `SEARCH_NAME_MATCH_CAP`). يُجلب أول `cap + 1` معرّفاً من فهرس FULLTEXT، ثم تُرتَّب الصفحة بين هذه المعرّفات بالمفتاح الأساسي. العدد المعروض لا يتجاوز السقف، وإن زاد المطابق تظهر رسالة تطلب إضافة كلمة أو فلتر. لا ينطبق السقف على مسار «كل الكلمات قصيرة» ولا على التصدير.

أمثلة:

| إدخال المستخدم | `forSearch` | الشرط |
|---|---|---|
| `عبد الرحمن احمد` | `عبدالرحمن احمد` | `+عبدالرحمن* +احمد*` |
| `محمد عز` | `محمد عز` | `+محمد*` و`(LIKE 'عز%' OR LIKE '% عز%')` |
| `عز` | `عز` | LIKE فقط (استثناء) |
| `ابو علي` | `ابوعلي` | `+ابوعلي*` |
| `"محمد"` | `محمد` | `+محمد*` |

**كتابة أعمدة فهرس الاسم (#385):** لا يُكتب `search_name` ولا `other_names` ولا `other_search_names` في `persons` بـ `upsert` (`INSERT ... ON DUPLICATE KEY UPDATE`) أبداً. في MySQL 8.4 / InnoDB يُعيد الـ upsert متعدد الصفوف الذي يغيّر عموداً مفهرساً FULLTEXT فهرسةَ **آخر صف فقط** في الأمر، فيخرج الباقون من الفهرس ولا يجدهم أي اسم، بما فيه الاسم المعتمد. الكتابة الجماعية تمرّ بـ `App\Support\BulkUpdateByKey` (أمر `UPDATE ... SET col = CASE id WHEN ... END WHERE id IN (...)` واحد لكل دفعة)، ويفشل `tests/Arch/NameIndexWritesTest.php` إن وُجد upsert على هذه الأعمدة. للتحقق في الاختبارات يُبحث عبر البحث الفعلي في التطبيق، لا بـ `SELECT COUNT(*) ... MATCH` الذي يُجاب من الفهرس وحده ويعدّ إدخالات قديمة.

### 7.4 البحث الذكي (صندوق واحد)

`SearchQueryClassifier::classify(string $input)` بعد تحويل الأرقام الهندية وحذف المسافات والفواصل:

| الإدخال | النوع |
|---|---|
| 9 أرقام بالضبط | هوية (Q1) دائماً، حتى لو بدأت بـ `05`، بلا أي بديل جوال (الخطة §7 وSRS FR-QRY-01: يُرجع صاحب الهوية فقط). عند عدم الوجود تظهر تلميحة «للبحث بالجوال أدخل الرقم كاملاً 05xxxxxxxx» |
| 10 أرقام تبدأ بـ `05` | جوال كامل (Q2a) |
| 3 إلى 8 أرقام تبدأ بـ `05` | بادئة جوال (Q2b) |
| غير ذلك من الأرقام | رفض: «أدخل 9 أرقام للهوية أو رقم جوال» |
| يحتوي حرفاً | اسم (7.3) |

---

## 8. مواصفة مفاتيح الكاش

**الإعداد:** Redis، ثلاث قواعد منفصلة: الكاش (`CACHE_STORE=redis`، `REDIS_CACHE_DB=1`)، الجلسات (`REDIS_SESSION_DB=2`)، الطوابير (`REDIS_QUEUE_DB=3`). بادئة `CACHE_PREFIX=aijtimaeia_`. الأسماء أدناه بدون البادئة. **لا بيانات شخصية** بأي قيمة أو مفتاح.

| المفتاح | القيمة | TTL | يبطل عند |
|---|---|---|---|
| `data_version` | عدد صحيح يزداد | دائم | يزيده `DataVersion::bump()` بعد commit |
| `search:{v}:{hash}` | `{"ids":[int...],"total":int}` | 300 ثانية | تلقائياً بتغيّر `v`، والباقي ينتهي بالـ TTL |
| `lookup:governorates` | `{id: name}` | دائم | تعديل الأدمن، نهاية الاستيراد |
| `lookup:sectors` | `{id: [name, governorate_id]}` | دائم | نفسه |
| `lookup:regions` | `{id: [name, sector_id]}` | دائم | نفسه |
| `lookup:org_tasks` | `{id: name}` | دائم | نفسه |
| `lookup:committees` | `{id: name}` | دائم | نفسه |
| `lookup:tree` | شجرة محافظة ← قواطع ← مناطق (معرّفات وأسماء) للفلاتر المترابطة | دائم | نفسه |
| `settings:all` | مصفوفة الإعدادات **بدون** `letter.header_image` | دائم | تعديل الإعدادات |
| `settings:letter_header_image` | data URI لصورة الترويسة (يُقرأ عند توليد PDF فقط) | دائم | تعديل صورة الترويسة |
| `spatie.permission.cache` | (الحزمة) | دائم | تعديل الأدوار/الصلاحيات |
| `stats:dashboard` | أعداد: الأشخاص (ومن يحتاج مراجعة ولكل محافظة)، قيد الانتظار وأقدمها، الدراسات حسب الحالة، المصروف والمرفوض هذا الشهر، الدراسات المنشأة والمبالغ المصروفة لكل عملة في آخر 12 شهراً، المراجعات المفتوحة حسب النوع، ومفتاح `external` للحالات الإنسانية: أعداد كل مرحلة، المصروف هذا الشهر لكل عملة، والمرفوض هذا الشهر (لا تُجمع العملتان، ويُعرض لمن يملك `external_cases.all_governorates` فقط) | دائم (يُستبدل بالـ Job) | `RefreshDashboardStatsJob` بعد أي تغيير |
| `stats:dashboard:meta` | `{computed_at, data_version, month}`؛ `month` شهر العمل (`Y-m` بتوقيت العمل) الذي حُسبت له أرقام «هذا الشهر»، وعند اختلافه عن الشهر الحالي تُعاد الحسابات عند أول قراءة | دائم | مع المفتاح السابق |
| `stats:report:{name}:{v}:{hash}` | نتيجة تقرير مجمّعة (أعداد ومجاميع لكل عملة) | 900 ثانية | بتغيّر `v` |
| `lock:persons-import` | قفل | حتى الانتهاء | |
| `lock:export:user:{id}` | قفل | حتى انتهاء التصدير (حد أقصى 10 دقائق) | |
| `lock:export:slot:{0,1,2}` | أقفال: حد 3 تصديرات متزامنة للنظام | نفسه | |

**تفاصيل:**
- **`v`** = قيمة `data_version`. إن لم يوجد المفتاح: `Cache::add('data_version', 1)` ثم القراءة.
- **`hash`** = `sha256` (مقتطع 32 حرفاً) لـ JSON قانوني (مفاتيح مرتبة) من:
  `{ "q": <الإدخال المطبّع>, "filters": {...مرتبة، بقيم معرّفات وقوائم مسموحة}, "sort": ..., "dir": ..., "page": n, "per_page": n }`.
  المفتاح يحوي hash فقط فلا يتسرب نص البحث (قد يكون هوية أو اسماً). لا يدخل المستخدم بالـ hash لأن النتائج لا تختلف بين المستخدمين (لا نطاق صفوف).
- **ما يرفع `data_version`** (بعد commit): إنشاء/تعديل/حذف/استعادة شخص، تغيير أدواره، إنشاء/تعديل/تغيير حالة/حذف دراسة، نهاية استيراد، تطبيق ربط أسماء بديلة، حل مراجعة طبّقت قيمة، تعديل قيمة مرجعية (اسم أو تعطيل).
- **الطابور:** `RefreshDashboardStatsJob` (`ShouldBeUniqueUntilProcessing`، `uniqueFor = 60`، `delay` قصير مثل 5 ثوانٍ، طابور `default`، tries 3، backoff `[10, 60, 300]`، `afterCommit`) فتتجمع الطلبات المتتالية بطلب واحد. استُخدم `UntilProcessing` وليس `ShouldBeUnique` لأن القفل يُفك عند بدء التنفيذ، فيُقبل طلب جديد أثناء التشغيل ولا تضيع تغييرات حصلت بعد قراءة الـ Job للأعداد. الأعداد كلها تُحسب بتوقيت العمل (القسم 2.3)، و«المرفوض هذا الشهر» يخدمه `idx_case_studies_rejected_at`.
- **الأخطاء:** فشل Redis لا يكسر البحث: قراءة الكاش في `try/catch` تتحول إلى تنفيذ الاستعلام (الكاش تحسين وليس شرط صحة).
- **المتصفح:** كل رد فيه بيانات شخصية `Cache-Control: no-store`.

---

## 9. الخصوصية والاحتفاظ بالبيانات

### 9.1 الحذف

- `persons`، `case_studies`، `users`: soft delete. الحذف يتطلب صلاحية (`persons.delete`، `case_studies.delete`، `users.manage`) ويُسجَّل.
- **حذف شخص عنده دراسة حية (غير محذوفة) مرفوض** (SRS افتراض 9)، وحذف الدراسة مسموح في أي حالة (افتراض 10، ودراسة «تم الصرف» بشروط FR-CS-10). الشخص المحذوف يختفي من البحث والتقارير والقوائم، وتبقى دراساته القديمة المحذوفة/التاريخية (`person_snapshot`).
- المستخدمون: عمود `deleted_at` محجوز فقط، **ولا ميزة حذف مستخدم**؛ يُعطَّل المستخدم (`is_active = 0`) ولا يُحذف.
- **الاستعادة** مسموحة لمن عنده `persons.delete`، وهي الطريق الوحيد لإعادة هوية محذوفة (UNIQUE يمنع إنشاء جديد بنفس الهوية).
- **لا حذف نهائي تلقائي** ولا جدولة تنظيف. الحذف النهائي عمل يدوي استثنائي بأمر artisan يطلب تأكيداً ويسجَّل.
- `person_roles`، `source_records`، `data_reviews` تُحفظ ما دام الشخص موجوداً.

### 9.2 ما يُدقَّق (`activity_log`)

| `log_name` | الأحداث |
|---|---|
| `person` | إنشاء، تعديل (الحقول المتغيرة فقط: قديم وجديد، `logOnlyDirty`)، حذف، استعادة |
| `person_view` | عرض تفاصيل شخص (**يُسجَّل بـ Job طابور `low`**): الموضوع والمستخدم والوقت فقط، بلا حقول |
| `case_study` | إنشاء، تعديل، تغيير حالة (مع السبب)، حذف. تعديل دراسة مصروفة يحفظ القديم والجديد للأعمدة المتغيرة (ومنها `amount` و`currency` والبند و`disbursed_at`)، و`properties.person_fields` بأسماء مفاتيح `person_snapshot` المتغيرة دون قيمها. و`checked` (فحص الكشوفات): قيد واحد لكل فحص قرأ أشخاصاً، بالأعداد فقط (`rows`، `people`، `received`، `not_received`، `review`، `not_found`، `duplicates`، `amount_differs`، `date_differs`، `ignored`)، دون اسم أو هوية أو اسم ملف أو بصمة؛ وتنزيل نتيجته قيد `export` (`sheet_check`، أعداد الأوراق) |
| `correspondence` | إنشاء وطباعة وحذف. `updated` عند تحديثها بتعديل دراسة مصروفة (FR-LTR-11): ما تغيّر من `total_amount` و`currency` و`reason` و`amount` (سطر الدراسة)، مع `properties.case_study_id` و`person_fields` بالأسماء فقط. و`updated` عند «حفظ وطباعة» من صفحة المراسلة (FR-LTR-12)، قيد واحد لكل حفظ غيّر مطبوعاً: الفردية `reason` و`task_title` قبل وبعد، والجماعية `properties.roles_changed` (عدد)، وأسماء حقول الشخص المملوءة في `person_fields`؛ بلا اسم أو هوية أو جوال |
| `export` | نوع التصدير، الصيغة، الأعمدة، عدد الصفوف، **مفاتيح الفلاتر فقط** (والنص الحر يُسجَّل كطول فقط) |
| `auth` | دخول ناجح/فاشل (اسم المستخدم المحاول لا يُسجَّل إن لم يكن موجوداً)، خروج، قفل |
| `user` | إنشاء، تعطيل، إعادة كلمة سر، تغيير الأدوار والصلاحيات |
| `settings` | تعديل (بلا قيمة صورة الترويسة) |
| `person` (موضوع «كشف محفوظ») | حفظ كشف (`imported`) بأعداده، وتعديل اسمه (قديم وجديد)، وربط سطر أو إضافته أو فك ربطه أو تعديله أو حذفه، واعتماد بيانات الملف أو إبقاء بيانات الهيكل (الإجراء ورقم السطر والسجل)، والإجراءات الجماعية (الأعداد)، وحذف الكشف (الأعداد). لا اسم أي شخص. الأشخاص المضافون لهم قيد `created` العادي |
| `lookup` | تعديل قيم مرجعية |
| `data_review` | حل مراجعة |
| `import` | بداية ونهاية تشغيلة (الأعداد فقط) |
| `audit_log` | `wiped`: تفريغ سجل التدقيق (FR-AUD-05)، المنفّذ والوقت و`rows` (عدد المحذوف) فقط؛ يُكتب دائماً حتى لو عُطّل `activitylog.enabled` |
| `martyr` | إنشاء وتعديل وعرض، وإرسال التحديث واعتماده ورفضه، و`imported` لكل استيراد بالأعداد فقط؛ بلا قيم شخصية |
| `budget` | `created`: حركة موازنة (مبلغ شهري أو رصيد إضافي أو تصحيح): البند والعملة ونوع الحركة وشهر الموازنة والمبلغ والتاريخ والملاحظة؛ وإنشاء صندوق وتعطيله وتفعيله (FR-BUD-02) |

- التعديل والتغيير الحالة وسجلها **داخل نفس الـ transaction** (لا طابور).
- حقول لا تُسجَّل أبداً: `search_name`، `password`، `remember_token`، `person_snapshot`، `raw_data`، `updated_at`.
- القيم القديمة والجديدة لحقول الشخص (اسم، جوال، هوية) تُخزَّن بالـ `properties` لأن الشاشة تعرضها؛ لذلك الجدول نفسه حساس ويُعرض بصلاحية `audit.view` فقط، وكل تبويب «سجل التعديلات» يتطلب `persons.view`.

### 9.3 ممنوع في الـ Logs والكاش والطوابير

- ملفات اللوج والاستثناءات وتتبع المكدس: معرّفات داخلية فقط (`person_id`، `case_study_id`، `user_id`، `import_run_id`، رقم الصف ورقم الدفعة). لا اسم ولا هوية ولا جوال. `ExceptionHandler` يمرّر رسائل `QueryException` بدون `bindings`.
- الكاش: IDs وأعداد وخرائط أسماء مرجعية فقط (القسم 8).
- حمولة الطوابير: معرّفات وأرقام فقط (مثل `RecordPersonView(personId, userId, occurredAt)`، على طابور `low`؛ و`prefetch` الـ hover في Inertia لا يسجّل عرضاً ولا يُحتسب من حد التفاصيل). ممنوع تمرير نموذج Eloquent بحقوله أو مصفوفة بيانات شخصية.
- مقاييس Pulse وslow query log: slow log لا يحفظ قيم الـ bindings (MySQL يسجل SQL بقيمه الحرفية؛ لذلك يُشغَّل `log_slow_extra` ولا يُسلَّم الملف خارج السيرفر، ويُدوَّر ويُحذف دورياً).

### 9.4 البيانات الخام للاستيراد

`source_records.raw_data` يحوي صفوف الإكسيل كما هي (بيانات شخصية). الاستيراد محلي، وقاعدة البيانات تُنقل للسيرفر بـ dump مشفّر. عرضها بصلاحية `persons.view_sources` فقط، وتُستثنى من التصدير العام ومن `activity_log`.

### 9.5 `person_snapshot` في دراسات الحالة

- **الغرض:** الكتاب يجب أن يُعاد توليده مطابقاً لما طُبع أول مرة حتى لو تغيّرت بيانات الشخص لاحقاً.
- **البنية** (JSON، مفاتيح ثابتة):

```json
{
  "national_id": "<9 digits, or national_id_raw when missing/invalid>",
  "id_status": "valid|invalid_checksum|invalid_format|missing",
  "full_name": "<display name>",
  "gender": "male|female",
  "birth_date": "YYYY-MM-DD",
  "marital_status": "married|single|widowed|divorced",
  "address": "<text>",
  "phone_primary": "05XXXXXXXX",
  "governorate": "<name>",
  "sector": "<name>",
  "region": "<name>",
  "task_title": "<text>"
}
```

- يُبنى من الشخص **بعد** تحديث بياناته (إن كان الزرّ «تعديل البيانات وإنشاء دراسة حالة») داخل نفس الـ transaction.
- الجنس وتاريخ الميلاد والحالة الاجتماعية والعنوان والجوال: قيمة السجل هي الغالبة، والفارغ فيه يُكمَل مما كُتب لهذه الدراسة (#370): من طلب العضو عند إرسال كتاب المحافظة، ومن لقطة الدراسة نفسها عند تعديلها، ومن لقطة الدراسة المكرَّرة في «صرف جديد». السجل نفسه لا يتغير.
- أسماء المحافظة والقاطع والمنطقة تُخزَّن **نصاً** (لا معرّفات) ليبقى الكتاب ثابتاً حتى لو أُعيدت تسمية القيمة المرجعية.
- يُقرأ فقط لتوليد الكتاب والتفاصيل. لا يُعدَّل بعد الإنشاء إلا مع تعديل الدراسة وهي `pending` أو `disbursed` (لا تُعدَّل لقطة المرفوضة). وإن انتقل الشخص إلى محافظة أخرى وبقيت الدراسة على محافظتها القديمة، تبقى قيمتا `sector` و`region` من اللقطة القديمة. المقارنة مفتاحاً مفتاحاً (MySQL يعيد ترتيب مفاتيح JSON، والمفتاح الناقص يساوي null).
- لا يُدخل إلى `activity_log` ولا إلى قوائم الدراسات (تُعرض منه عند فتح التفاصيل أو الـ PDF فقط).
- إن كانت هوية الشخص مفقودة أو غير صالحة: `national_id = national_id ?? national_id_raw` مع `id_status`؛ ويُسمح بإنشاء الدراسة مع تحذير (SRS افتراض 32).
- **جدول «الكتب السابقة» داخل الكتاب** (SRS افتراض 5 و6): كتب الشخص الحية (غير المحذوفة) ذات `id` أصغر من الدراسة الحالية، بكل الحالات، وآخر 50. الجدول يُبنى حياً بالحالة الحالية، والاسم من `person_snapshot` لكل كتاب سابق، ويُطبع المبلغ مع عملته.

---

## 10. قرارات التصميم

قرارات اتُّخذت لأن الخطة صامتة أو غير حاسمة. لكل قرار سطر واحد بسببه.

### الاتفاقيات والمخطط

1. **collation = `utf8mb4_0900_ai_ci`، و`utf8mb4_bin` لأعمدة `*_normalized` الفريدة:** أسرع افتراضي لـ MySQL 8.4، والتفرد الحرفي يمنع دمجاً صامتاً.
2. **`ascii_bin` للهوية والجوال والـ hashes:** مقارنة دقيقة وفهرس أصغر.
3. **مفاتيح `SMALLINT` للمحافظات والقواطع واللجان، و`INT` للمناطق والمهام، و`BIGINT` للبيانات الكبيرة:** تصغير الفهارس الثانوية التي تحمل الـ PK.
4. **الـ enums `VARCHAR` وليست `ENUM` ولا `TINYINT`:** إضافة قيمة بلا `ALTER` ثقيل، ومعنى واضح بالاستعلامات.
5. **soft delete على `persons` و`case_studies` و`users` فقط:** حماية التدقيق ورقم الصادر، والمرجعيات تُعطَّل بـ `is_active`.
6. **`ON DELETE`: `RESTRICT` للأب بالهرم ودراسات الشخص، `SET NULL` للمراجع والمنشئين، `CASCADE` للأدوار والمصادر:** لا فقد بيانات صامت، ولا أيتام.
7. **`DATETIME` لأوقات الأحداث و`TIMESTAMP` لـ `created_at/updated_at`:** يتجنب حد 2038 للأحداث، ويبقى معيار Laravel للباقي.
8. **عمود `national_id_raw` إضافي:** لحفظ الهوية الغلط دون تلويث العمود الفريد ودون فقد القيمة.
9. **`national_id` يكون `NULL` للمفقودة وللصيغة الغلط، ويُخزَّن للخانة الغلط فقط:** UNIQUE يقبل NULL المتعدد، والـ 9 أرقام الغلط لا تزال مفتاحاً صالحاً للمطابقة.
10. **`persons.national_id` بقي `VARCHAR(12)` كما بالخطة رغم أن القيمة 9:** الالتزام بالخطة وهامش لتغيّر الصيغة.
11. **عمود `committee_key` المولّد وتوسعة UNIQUE الأدوار بالجنة:** بدونه يُحجب دور بنفس المسمى بلجنتين، ولا يعمل UNIQUE مع NULL.
12. **`scope_id` بـ `lookup_aliases` (توسعة فهرس الخطة):** المثال «وسط» ← «وسط بيرسالم» يتطلب نطاقاً، والفهرس `(type, alias_normalized)` لا يسمح بذلك.
13. **`lookup_aliases.target_id` بلا FK:** الهدف يتغير حسب `type`؛ التحقق في الخدمة.
14. **`name_normalized` للمراجع = `forSearch` الكاملة (شامل دمج «ابو» و«عبد ال»):** يوحّد `أبوعين/أبو عين` تلقائياً بلا alias.
15. **ؤ ← و، ئ ← ي، ء تُحذف، والفارسية ی ک تُحوَّل:** تسامح بالبحث مع أنماط الكتابة المتبادلة الشائعة.
16. **`forSearch` تستبدل الرموز بمسافة (ليس بحذفها):** تبقى حدود الكلمات سليمة لـ FULLTEXT.
17. **دمج «عبد ال» قبل «ابو»، و«ابو» مع الكلمة التالية فقط:** ترتيب يعطي `ابوعبدالله` بشكل حتمي. لا دمج لـ «ام/ابن/بن» (YAGNI).
18. **`forDisplay` بـ NFC وحذف التشكيل والتطويل مع الإبقاء على الهمزات:** الخطة تطلب تنظيف التشكيل والتطويل، ولا تطلب تغيير الحروف.
19. **تطبيق `search_name` و`name_normalized` في Observer:** منع عدم اتساق قيمة يدوية. مسارات الجملة (`upsert`) لا تشغّل الـ observer، فتستدعي `forSearch()` صراحة (3.3).
20. **صورة الترويسة `data URI` داخل `settings.value` (≤ 1MB):** الخطة تمنع تخزين ملفات على السيرفر وتطلب صورة من الإعدادات.
21. **تسلسل رقم الصادر سنوي (`name, year`):** الخطة جعلت `(outgoing_number, outgoing_year)` فريداً، وهذا يعني إعادة الترقيم كل سنة.
22. **توليد الرقم داخل نفس transaction حفظ الدراسة:** فشل الحفظ لا يترك فجوة بالأرقام.
23. **عمود إضافي بـ `case_studies`: `task_title`:** الكتاب يطبع المهمة المعدّلة. أما الموقّع فلم يعد عموداً: يُقرأ دائماً من الإعدادات الحالية (قرار صاحب المنتج بتاريخ 2026-11-26).
24. **سبب «التراجع» يُحفظ بـ `activity_log` لا بعمود:** يحتاج السجل كل تراجع (قد يتكرر)، لا آخر واحد.
25. **المبلغ `amount` غير مفهرس:** لا استعلام يفلتر به، والتجميع على الفترة والعملة يمر بفهارس التاريخ.
26. **`email` يصبح اختيارياً بجدول `users`، ولا `password_reset_tokens` ولا `email_verified_at`:** لا استرجاع بالبريد.
27. **`job_batches` و`failed_jobs` (database-uuids) تبقى بـ MySQL، والباقي (`jobs`، `sessions`، `cache`) محذوف:** الدفعات تحتاج حالة دائمة، والباقي يعمل على Redis.
28. **فهرس مستقل لكل FK (`sector_id`، `region_id`، `created_by`...)، رغم قلة الاستعلام بها:** قاعدة الخطة «كل FK له فهرس»، وتكلفتها قليلة على جدول يُكتب نادراً.

### الاستيراد والدمج

29. **تعارض اسم بين ملفين لا يمنع دمج الأدوار والعلامات:** الهوية هي مفتاح الدمج، والخطأ الإملائي كثير. المراجعة تلتقط الباقي.
30. **التكرار داخل نفس الملف باسم مختلف لا يُدمج إطلاقاً (لا أدوار ولا علامات):** نص الخطة. الاسمان قد يكونان شخصين مختلفين.
31. **جوال مختلف يملأ `phone_secondary` إن كان فارغاً، ولا يُنشئ مراجعة:** معلومة إضافية حقيقية، والخطة لا تعالج الحالة.
32. **أي ملف غير الأساسي لا ينشئ قيماً مرجعية (ما عدا اللجان)، والأساسي ينشئ:** الخطة تقول إن غير المربوط يبقى فارغاً مع مراجعة، فكان لا بد من مصدر يبني المرجعيات.
33. **الأسماء البديلة (من CSV محلي بـ `--aliases` ومن ملف البذر) تُحمَّل قبل القراءة:** للوصول إلى 612 مهمة من 618.
34. **8 و10 أرقام: `invalid_format` بلا حشو ولا قصّ:** التخمين قد يدمج شخصين.
35. **أرقام الهوية العلمية فاقدة الدقة (نص) مرفوضة:** أصفار مُلحقة تعني أرقاماً ضاعت.
36. **9 أرقام متطابقة (أصفار) = `invalid_format`:** خانة التحقق تنجح بها صدفة.
37. **صف بلا هوية صالحة يُنشئ شخصاً ولا يُرفض:** الشخص حقيقي، ويُطابَق بالموضع ثم الـ hash ثم (اسم + جوال) معاً، ولا يُطابَق بالاسم وحده.
38. **الجوال غير الصالح `null` بلا مراجعة، ويُعدّ في العدّاد:** آلاف القيم الغلط ستغرق قائمة المراجعة بلا فائدة.
39. **النص مع الجوال (مثل «جوال 059...») يُعدّ غير صالح:** تجنب تخمين، والقيمة الأصلية محفوظة.
40. **`--dry-run` بمحرك الدمج الكامل ومُخرج `NullPersonWriter` بدل rollback:** نفس الكود ونتائج أصدق، وبلا transaction ضخمة.
41. **`source_records` فريد بالموضع، و`row_hash` فهرس غير فريد:** صفوف متطابقة المحتوى بمواضع مختلفة مسموحة.
42. **مراجعة بمفتاح `review_key` فريد:** الاستيراد قابل للإعادة بلا مراجعات مكررة، والمحلولة لا تُفتح.
43. **أعمدة الاكتشاف: عنوان «رقم الوطنية» مع «الهوية» = جوال، والتفريق بالمحتوى (≥ 80%) للباقي:** الخطة ذكرت المشكلة ولم تحدد الحل.
44. **المسمى التنظيمي المكرر يتحول لدورين:** لا فقد، ولا افتراض أي واحد هو الأصح.
45. **الأمر يرفض التشغيل بـ `production` ويستخدم قفلاً:** الاستيراد محلي حسب الخطة، ومنع تشغيلين.

### الاستعلام والكاش

46. **الترتيب المسموح: `full_name`، `national_id`، `id` فقط:** هي الأعمدة المفهرسة المفيدة للمستخدم. الترتيب بأسماء المحافظة/القاطع يتطلب JOIN أو فهرس إضافي.
47. **LIKE للكلمات القصيرة على بداية الكلمة (`'عز%'` و`'% عز%'`) وليس `%عز%`:** اتساق مع بحث بدايات الكلمات بـ `*`.
48. **مسار «كل الكلمات قصيرة» مسموح بلا فلتر (مسح كامل، الاستثناء الوحيد)، بحد أدنى حرفين:** الخطة 11.3 وSRS FR-QRY-02 يشترطان أن «عز» تعمل. (عُدِّل: كان يطلب فلتراً مفهرساً.) يُعاد القياس في M9-01.
49. **9 أرقام = هوية دائماً بلا بديل جوال:** الخطة §7 وSRS FR-QRY-01 قاطعان. (عُدِّل: كان يجرّب 56/59 كجوال.) عند عدم الوجود تلميحة لإدخال الجوال كاملاً.
50. **بحث الجوال يقبل بادئة 3-8 أرقام تبدأ بـ 05 (range):** ملاءمة للمستخدم بلا فهرس جديد؛ 9 أرقام محجوزة للهوية، و10 أرقام جوال كامل.
51. **كاش البحث لا يتضمن المستخدم بالمفتاح:** النتائج لا تختلف بالمستخدم (لا نطاق صفوف).
52. **تقارير مكاشة بـ TTL قصير ونسخة البيانات، واللوحة بـ Job فريد:** بحسب خطة التحديث بالخلفية.
53. **فشل Redis لا يكسر الطلب:** الكاش تحسين وليس شرطاً.
54. **اختبارات EXPLAIN تقبل `type=index` بحالتين محددتين فقط (ترتيب بالاسم، وتجميع مغطى):** حتى لا يفشل CI على استعلامات سليمة.
55. **فلاتر `is_verified` و`gender` و`source` ثانوية فقط، وحدها 422:** عدّها مسح كامل ولا مبرر لفهرس بانتقائية منخفضة.
56. **`APP_TIMEZONE=UTC` مع توقيت عرض `APP_BUSINESS_TIMEZONE`:** التخزين الموحد أسلم، و«اليوم/الشهر/السنة» تُحسب بتوقيت العمل ثم تُحوَّل حدودها لـ UTC.
57. **`letter_date` = تاريخ الإنشاء بتوقيت العمل وغير قابل للتعديل، و`outgoing_year` من سنته:** يمنع تضارب السنة والرقم (SRS افتراض 25).
58. **رقم الصادر يُحجز في آخر خطوة بالـ transaction، و«التالي» يُدخله الأدمن N ويُخزَّن `last_number = N-1`:** قفل أقصر وسلوك مفهوم للأدمن؛ لا إنقاص ولا إعادة استخدام لرقم محذوف.
59. **بحث رقم الصادر بلا سنة = السنة الحالية:** `const` دائماً بدل `ref` عبر كل السنوات.
60. **الفهرسان `idx_case_studies_letter_date` و`idx_case_studies_rejected_at` إضافة لفهارس الخطة:** تخدم القوائم/التقارير بالفترة وحدها واللوحة.
61. **التراجع يصفّر `rejection_reason` ويحفظ الحالة السابقة كاملة في `activity_log.properties`، بقفل صف:** لأن الأعمدة تُصفَّر.
62. **`users.must_change_password` و`users.ui_preferences` (JSON):** إجبار تغيير كلمة المرور بعد إنشاء/إعادة تعيين الأدمن؛ وحفظ تفضيلات الأعمدة بلا تدقيق ولا رفع `data_version`.
63. **صورة الترويسة خارج `settings:all` وبمفتاح كاش مستقل، وتُفحص بايتاتها (PNG/JPG ≤ 1MB):** لا تحميل ميغابايت مع كل طلب، ولا SVG.
64. **`RefreshDashboardStatsJob` بـ `ShouldBeUniqueUntilProcessing` مع تأخير قصير:** `ShouldBeUnique` يُسقط تغييراً يحصل أثناء التنفيذ.
65. **الجوال غير الصالح يُحصى في تقرير التشغيلة ولا يُنشئ صف مراجعة، والاسم يُحفظ بعد التنظيف:** القرار 38 محفوظ، وSRS FR-IMP-02 عُدِّل ليتفق معه (افتراض 28).
66. **ترتيب قائمة قيد الانتظار الأقدم أولاً:** SRS FR-APR-06 (من يُنتظر أطول يُعالج أولاً).
67. **اسم Job عرض الشخص `RecordPersonView`:** يتفق مع الـ backlog.
68. **المنتج لا يمنع إنشاء دراسة لشخص هويته مفقودة/غير صالحة، بل يحذّر:** افتراض آمن (SRS افتراض 32) ويُسأل عنه.

---

## 11. ثغرات وتناقضات في الخطة

| # | الملاحظة | التعامل المعتمد هنا |
|---|---|---|
| 1 | الخطة: الهويات الغلط «~200» (القسم 3) و«~220» (القسم 17) | الهدف 220 ± 15 (6.14) |
| 2 | الخطة: اختلافات المحافظة «11» (القسم 3) و«~20» (القسم 17) | الهدف نطاق 11 إلى 20، ويُثبَّت الرقم عند أول dry-run |
| 3 | 97,443 + 471 + 12 = 97,926 وليس 97,916 | تسامح ±100، والفرق على الأرجح 10 تكرارات أو صفوف مرفوضة. يتأكد بأول dry-run |
| 4 | ملف القيادة: 20 شيت لجنة مقابل 19 لجنة | الاكتشاف يعتمد عمود اللجنة أولاً ثم اسم الشيت؛ قد يكون شيتان للجنة واحدة أو شيت ليس لجنة. **يبقى مفتوحاً حتى أول dry-run محلي:** تقرير الـ dry-run يسرد أسماء اللجان لكل شيت (أسماء لجان فقط بلا بيانات شخصية)، فإما يُربط الشيت الزائد بلجنته بـ alias في `lookup_aliases`، أو يُذكر في التقرير كشيت ليس لجنة |
| 5 | القيادة: 559 هوية، منها 146 بالأساسي، فيبقى 413 خارجه، لكن المضاف 12 فقط | يعني أن حوالي 401 منهم بملف النثرية؛ يُتحقق منه بالـ dry-run |
| 6 | الفهرس `UNIQUE (person_id, source, title_normalized)` يمنع نفس المسمى بلجنتين ولا يعمل مع NULL | وُسّع بـ `committee_key` (القرار 11) |
| 7 | الفهرس `UNIQUE (type, alias_normalized)` لا يدعم الأسماء المقيَّدة بمحافظة | أُضيف `scope_id` (القرار 12) |
| 8 | `UNIQUE (parent_id, name_normalized)` للجداول المرجعية كلها، لكن المحافظات والمهام واللجان بلا أب | `UNIQUE (name_normalized)` لها |
| 9 | الخطة: «صفحة 100 شخص = استعلامان»، مع deferred join وكاش الـ IDs يصبح الأمر 3 عند الكاش البارد | استعلامان عند الكاش الدافئ، 3 عند البارد (7.2) |
| 10 | البحث الذكي: 9 أرقام = هوية، لكن جوال بلا صفر = 9 أرقام | القرار 49: 9 أرقام هوية دائماً، بتلميحة للجوال الكامل |
| 11 | ترتيب الأعمدة «بالأعمدة»، لكن الفهرسة تسمح فقط بثلاثة | القرار 46 |
| 12 | لا ذكر لإعادة الترقيم السنوي لرقم الصادر | **محسوم**: الخطة §6 تعتمد `outgoing_year` والتسلسل السنوي (القرار 21 وSRS افتراض 3). يبقى سؤال المنتج عن `letter_date` (افتراض 25) |
| 13 | لا ذكر لتخزين صورة الترويسة، مع منع الملفات بالسيرفر | القرار 20 |
| 14 | «السكن» ضمن بيانات الشخص بالخطة (القسم 7)، بينما نوع السكن موجود بالدراسة فقط | `persons.address` للعنوان، و`housing_type` بالدراسة فقط |
| 15 | الخطة لم تحدد وجهة «التراجع» ولا مكان سببه | يعود لـ `pending`، والسبب بالتدقيق (4.6، القرار 24) |
| 16 | إعداد `Pulse` يضيف جداول MySQL غير مذكورة بالخطة | مدرجة (3.13) |
| 17 | لا ذكر لإجبار تغيير كلمة المرور ولا لحفظ تفضيلات الأعمدة | `users.must_change_password` و`users.ui_preferences` (القرار 62) |
| 18 | الخطة لا تحدد ترتيب قائمة قيد الانتظار والـ DM كان الأحدث أولاً بينما SRS الأقدم أولاً | الأقدم أولاً (القرار 66) |
| 19 | الخطة تفترض توقيت `APP_BUSINESS_TIMEZONE` للتطبيق بينما التخزين UTC | `APP_TIMEZONE=UTC` وعرض بتوقيت العمل (القرار 56) |
| 20 | فلاتر `is_verified`/`gender`/`source` لا فهرس يخدمها وحدها، وعددها مسح كامل | ثانوية فقط، وحدها 422 (القرار 55). يُسأل المنتج إن كانت مطلوبة وحدها |
| 21 | الخطة لا تحدد حدّ كلمة المرور ولا أرقام الصادر المحذوفة | SRS افتراضات 30 و25؛ المحذوف لا يُعاد (القرار 58) |
