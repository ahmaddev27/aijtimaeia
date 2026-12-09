# دليل النشر والتشغيل

يشرح هذا الدليل تشغيل النظام على خادم VPS واحد بـ Docker Compose. الخدمات: `caddy` و`app` و`horizon` و`scheduler` و`pulse` و`mysql` و`redis` (الملف `docker/compose.prod.yml`).

## تحذير أساسي: Docker يتجاوز UFW

أي بورت يُنشر من حاوية يفتحه Docker في جدار الحماية متجاوزاً UFW. لذلك:

- المنشور في `docker/compose.prod.yml` هو `80` و`443` من `caddy` فقط.
- لا يُضاف `ports:` لأي خدمة أخرى أبداً (MySQL وRedis على شبكة `internal: true` بلا أي بورت).
- مهمة CI `compose-smoke` تفشل إذا ظهر أي بورت منشور غير 80 و443.

## 1. التثبيت الأول

### 1.1 الخادم
1. Ubuntu LTS (22.04 أو 24.04) نظيف، وحساب إداري غير root فيه مفتاح SSH صالح (جرّب الدخول به أولاً).
2. فعّل تشفير القرص من لوحة المزوّد إن كان يدعمه (لا يمكن فحصه من داخل المستودع).
3. نفّذ سكربت التقوية مرة واحدة كـ root، مع عناوين IP الإدارة:
   ```bash
   sudo ADMIN_USER=deploy ADMIN_IPS="203.0.113.10 203.0.113.11" docker/server/harden.sh
   ```
   يضبط: SSH بمفتاح فقط ودون root، وUFW (يسمح بـ 80 و443 للجميع، وSSH لعناوين الإدارة فقط)، وfail2ban، والتحديثات الأمنية التلقائية. أبقِ الجلسة مفتوحة وجرّب دخولاً جديداً قبل إغلاقها.
4. ثبّت Docker Engine وإضافة Compose من المستودع الرسمي لـ Docker.

### 1.2 مجلدات التثبيت
```bash
sudo mkdir -p /opt/aijtimaeia/caddy/data /opt/aijtimaeia/caddy/config
sudo chown -R 10001:10001 /opt/aijtimaeia/caddy        # مستخدم Caddy غير root
sudo chown deploy:deploy /opt/aijtimaeia
```

### 1.3 ملف `.env` (الأسرار على الخادم فقط)
أنشئ `/opt/aijtimaeia/.env` من `.env.example` بصلاحية `chmod 600`، وعبّئ على الأقل:

| المتغير | ملاحظة |
|---|---|
| `APP_BUSINESS_TIMEZONE` | **إلزامي.** المنطقة الزمنية IANA للمؤسسة (بصيغة `Region/City`)، وعليها يُحسب «اليوم» و«الشهر» وسنة رقم الصادر وموعد النسخ الاحتياطي. لا قيمة افتراضية في المستودع: يرفض `deploy.sh` النشر إذا كانت فارغة، ويرفض التطبيق الإقلاع (استثناء عند التشغيل) إذا غابت أو لم تكن معرّفاً صالحاً. اطلب القيمة من المالك ولا تُكتب في المستودع |
| `APP_KEY` | `php artisan key:generate --show` من أي نسخة محلية؛ يُحفظ نسخة منه خارج الخادم |
| `SESSION_ENCRYPT` | `true` في الإنتاج (الافتراضي في `.env.example` وفي `docker/compose.prod.yml`)؛ تُشفَّر بيانات الجلسة في Redis بمفتاح `APP_KEY`، وتغيير المفتاح يُنهي الجلسات القائمة |
| `AUTH_REMEMBER_MINUTES` | مدة cookie «تذكرني» بالدقائق (الافتراضي `10080` أي أسبوع). مهلة الخمول للجلسة (`SESSION_LIFETIME`) لا تتأثر؛ والـ cookie تعيد المستخدم بلا كلمة مرور، ثم تُطلب كلمة المرور مرة قبل أي تصدير أو طباعة أو إدارة |
| `TWO_FACTOR_REQUIRED` | `false` افتراضياً: التحقق الثنائي اختياري. اجعله `true` ثم أعد إنشاء الحاويات لفرضه على كل مستخدم غير معفى |
| `APP_URL` | `https://<النطاق>` |
| `APP_DOMAIN` | النطاق الذي يوجّه سجل DNS إلى الخادم |
| `DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD` | يُنشأ مستخدم MySQL بهذه البيانات وصلاحياته على قاعدته فقط |
| `REDIS_PASSWORD` | كلمة مرور قوية عشوائية بلا علامات اقتباس أو شرطة مائلة عكسية أو مسافات (`openssl rand -hex 24`) |
| `INTAKE_TICKET_KEY` | مفتاح HMAC لأرقام تذاكر الطلبات، 32 حرفاً على الأقل ويُنشأ مرة واحدة: `php -r "echo bin2hex(random_bytes(32));"`. **لا يُغيَّر بعد توليد التذاكر**: تغييره يُبطل البحث عن كل تذكرة قائمة. يُحفظ نسخة منه خارج الخادم، وبدونه يفشل توليد التذاكر والبحث بخطأ صريح |
| `INTAKE_TICKET_KEY` (ملاحظة) | تُولَّد التذاكر على الخادم الإنتاجي وحده، ولا تُولَّد أبداً على نسخة محلية من البيانات: التذكرة المصنوعة بمفتاح آخر لا تطابق هنا ولا يُعثر عليها |
| `INTAKE_TICKET_DAYS` | اختياري، 30 افتراضياً: عمر التذكرة بالأيام |
| `INTAKE_DOMAIN` | اختياري، فارغ افتراضياً: اسم النطاق الثاني للرابط العام لطلبات الأعضاء (مثل `<اسم-النطاق-الثاني>` يشير سجل DNS له إلى الخادم نفسه). فارغ = الرابط العام مغلق ولا تُسجَّل مساره. يمرّره `compose.prod.yml` إلى Caddy الذي يطلب له شهادة تلقائياً. اترك `SESSION_DOMAIN` فارغاً حتى لا تُشارك الجلسة بين النطاقين |
| `INTAKE_MAX_FAILED_ATTEMPTS`, `INTAKE_VERIFIED_MINUTES` | اختياري: عدد الهويات الخاطئة قبل إلغاء التذكرة (3)، وعمر حالة التحقق في الجلسة بالدقائق (30) |
| `INTAKE_VERIFY_PER_IP`, `INTAKE_VERIFY_GLOBAL`, `INTAKE_REQUESTS_PER_IP`, `INTAKE_REQUESTS_GLOBAL` | اختياري: حدود الدقيقة للتحقق والطلبات العامة لكل IP وللنظام كله (10 و60 و60 و300 بالترتيب المذكور) |

يرفض `deploy.sh` النشر إذا كان `APP_KEY` أو `DB_PASSWORD` أو `REDIS_PASSWORD` أو `APP_BUSINESS_TIMEZONE` فارغاً أو `null` أو احتوت كلمة مرور Redis على رموز غير مسموحة، ولا يطبع القيم. مستوى السجل في الإنتاج `warning` دائماً (`PROD_LOG_LEVEL` لتغييره)؛ قيمة `LOG_LEVEL` في `.env` تُتجاهل.

#### حدود الذاكرة وعدد العمّال (خادم 4 GB)
كل خدمة لها `mem_limit` في `docker/compose.prod.yml` وتُضبط من `.env`: `MYSQL_MEM_LIMIT` (1536m، و`innodb_buffer_pool_size` 896M في `docker/mysql/my.cnf`)، `REDIS_MEM_LIMIT` (256m)، `APP_MEM_LIMIT` (1g)، `HORIZON_MEM_LIMIT` (512m)، `SCHEDULER_MEM_LIMIT` (256m)، `PULSE_MEM_LIMIT` (256m)، `CADDY_MEM_LIMIT` (128m). عدد عمّال PHP-FPM `FPM_MAX_CHILDREN` (الافتراضي 10، نحو 100 MB لكل عامل)، ولرابط الأعضاء العام مجمّع مستقل صغير `FPM_INTAKE_CHILDREN` (الافتراضي 3، المنفذ 9001) كي لا يستهلك فيضان عليه عمّال النظام. يحدّ Redis ذاكرته بـ `REDIS_MAXMEMORY` (الافتراضي 160mb تحت `REDIS_MEM_LIMIT` لتبقى مساحة لنسخ AOF) بسياسة `volatile-lru`: تُطرد عند الامتلاء المفاتيح ذات المدة فقط (الجلسات وعدّادات الحدود وكاشات TTL)، أما قوائم الطوابير والمفاتيح الدائمة فلا مدة لها فلا تُطرد. على خادم أكبر ارفع `FPM_MAX_CHILDREN` و`APP_MEM_LIMIT` معاً، وقِس بـ `docker stats` و`ps --no-headers -o rss -C php-fpm` داخل حاوية `app`. التصدير والـ PDF يبقيان بثّاً مع مهلات طويلة، لذلك لا تخفّض `APP_MEM_LIMIT` تحت 1g.

كلمات المرور عشوائية وطويلة (`openssl rand -hex 24`). لا تُكتب في أي ملف داخل المستودع.
مستخدم root في MySQL له كلمة مرور عشوائية لا تُحفظ؛ التطبيق لا يحتاجه. للصيانة الاستثنائية استخدم `docker compose exec mysql` مع إعادة تهيئة موثقة من MySQL.

### 1.4 الدخول إلى GHCR (مرة واحدة)
الصورة خاصة. أنشئ على GitHub توكناً بصلاحية `read:packages` فقط ثم على الخادم:
```bash
echo "<التوكن>" | docker login ghcr.io -u <مستخدم-github> --password-stdin
```

### 1.5 أسرار GitHub (Settings > Secrets and variables > Actions)
| السر | المعنى |
|---|---|
| `DEPLOY_HOST` | عنوان الخادم |
| `DEPLOY_USER` | المستخدم الإداري |
| `DEPLOY_SSH_KEY` | مفتاح SSH خاص مخصص للنشر فقط |
| `DEPLOY_KNOWN_HOSTS` | ناتج `ssh-keyscan -p <port> <host>` (يُتحقق منه يدوياً) |
| `DEPLOY_PORT` | اختياري، الافتراضي 22 |
| `DEPLOY_PATH` | اختياري، الافتراضي `/opt/aijtimaeia` |

أنشئ أيضاً بيئة (Environment) باسم `production` في GitHub، **وإضافة Required reviewers عليها خطوة إلزامية** في قائمة تجهيز الخادم (لا يُنشر شيء قبل موافقة مراجع)، مع تقييد فروع النشر على `main`. يعمل workflow النشر (البناء والنشر والرجوع) فقط عند تشغيله من `main`.
`harden.sh` يقيّد SSH بعناوين `ADMIN_IPS`، لذلك لا يصل مشغّل GitHub العادي إلى خادم مقسّى. المساران المدعومان: (أ) تشغيل `docker/server/deploy.sh` على الخادم نفسه (القسم 2)، أو (ب) تشغيل workflow النشر على self-hosted runner عنوانه ضمن `ADMIN_IPS`.

## 2. النشر

من GitHub: Actions > Deploy > Run workflow (الحقل `rollback_tag` فارغ). يقوم بـ:
1. بناء صورة الاختبار وتشغيل `composer test` داخلها.
2. بناء صورة الإنتاج ورفعها إلى GHCR بوسم الـ commit الكامل.
3. نسخ ملفات `docker/` إلى الخادم عبر SSH وتشغيل `docker/server/deploy.sh <الوسم>`، الذي يسحب الصورة ويشغّل المجموعة وينتظر أن تصبح كل الخدمات سليمة.

النشر اليدوي من الخادم (مثلاً بعد انقطاع GitHub):
```bash
cd /opt/aijtimaeia && docker/server/deploy.sh <الوسم> ghcr.io/<المالك>/<المستودع>
```
لا يعمل الـ migration تلقائياً أبداً.

## 3. الـ Migration (خطوة منفصلة وواعية)

1. خذ نسخة احتياطية أولاً (انظر قسم النسخ الاحتياطي).
2. معاينة: `docker/server/migrate.sh --pretend`
3. تنفيذ: `docker/server/migrate.sh` (يشغّل `php artisan migrate --force` داخل حاوية `app`).

## 4. الرجوع إلى نسخة سابقة

الرجوع = نشر وسم أقدم (لا بناء ولا رفع):
- من GitHub: Run workflow وضع الوسم القديم في `rollback_tag`.
- أو من الخادم: `docker/server/deploy.sh <الوسم-القديم>`. يُحفظ الوسم السابق في `/opt/aijtimaeia/.deploy.env` (`PREVIOUS_IMAGE_TAG`).

ملاحظات: الـ migrations لا تُعاد للخلف تلقائياً؛ إذا غيّرت النسخة الجديدة المخطط فاستعد النسخة الاحتياطية أو اكتب migration عكسي قبل الرجوع. حجم `public` مرتبط بالوسم فيرجع معه ملف assets الصحيح. بعد نجاح كل نشر يحذف `deploy.sh` أحجام `public` لكل وسم غير الحالي والسابق.

مجلد `public` يملؤه من الصورة مرة واحدة service قصير العمر اسمه `public-init` (الوحيد الذي يركّبه للكتابة)، ثم يركّبه `app` و`caddy` للقراءة فقط (`:ro`)، فلا يستطيع أحد كتابة ملف `.php` فيه ليُنفَّذ. `horizon` و`scheduler` لا يركّبانه. يفحص CI ذلك في `compose-smoke`. لا يُستخدم `read_only` على الجذر في `app` لأن Laravel وmPDF يكتبان في `storage` و`/tmp`؛ يُستخدم في `caddy` و`redis` (مساراتهما كلها أحجام أو tmpfs). كلمة مرور Redis تُكتب في ملف إعداد على tmpfs عند الإقلاع فلا تظهر في `ps`.

## 5. النقل إلى خادم جديد
1. جهّز الخادم الجديد (القسم 1) واستنسخ `/opt/aijtimaeia/.env` بالاحتفاظ بنفس `APP_KEY` (ضروري لفك المشفّر).
2. خذ نسخة احتياطية من القديم واستعدها على الجديد (انظر قسم النسخ الاحتياطي).
3. انشر آخر وسم بـ `deploy.sh`، ثم تحقق من `https://<النطاق>/up`.
4. بدّل سجل DNS (خفّض TTL قبل ذلك بيوم)، وراقب الشهادة.
5. أوقف القديم بعد التأكد، وامسح بياناته بأمان.

## 6. التشغيل اليومي
- الحالة: `docker compose --env-file .env --env-file .deploy.env -f docker/compose.prod.yml ps`
- اللوجات (مدوّرة 10MB × 5 لكل حاوية): نفس الأمر مع `logs --tail=100 app`.
- سجل MySQL البطيء `slow.log` يحوي نص SQL (قد يتضمن أسماء أو هويات بحث)، فهو بصلاحية 600 لمستخدم `mysql` ويُدوَّر بـ `docker/server/rotate-slow-log.sh` (نسخ ثم تفريغ، 7 نسخ). يعمل بعد كل نشر، وأضف تشغيله يومياً: `0 3 * * * INSTALL_DIR=/opt/aijtimaeia /opt/aijtimaeia/docker/server/rotate-slow-log.sh`. لا يُرسل الملف خارج الخادم، ويفحصه `ci-smoke.sh`.
- كل الحاويات `restart: unless-stopped` وبلا root، ولكل خدمة healthcheck.
- **Pulse عبر Redis:** يفرض ملف compose القيمتين `PULSE_INGEST_DRIVER=redis` و`PULSE_REDIS_CONNECTION=queues` لكل حاويات Laravel، فلا يلزم تعديل `.env` على الخادم. كل طلب يضيف قياساته إلى stream في قاعدة Redis الخاصة بالطوابير (رقم 3، لا يمسّها `cache:clear`)، وحاوية `pulse` (`php artisan pulse:work`، حد ذاكرة `PULSE_MEM_LIMIT`) تجمعها وتكتبها في `pulse_aggregates` دفعات: upsert واحد لكل (فترة، مفتاح) في الدفعة بدل واحد لكل طلب، فلا ينتظر المستخدمون أقفال الصفوف الساخنة (مثل `spatie.permission.cache` و`settings:version`). إن توقفت `pulse` لم يتأثر أي طلب، لكن اللوحة تتأخر ويكبر الـ stream حتى يقلّمه Pulse (`PULSE_INGEST_KEEP`، 7 أيام). عند النشر الأول يكفي `up -d` (يبني الحاوية الجديدة)، ولا خطوة يدوية. التطوير المحلي على Laragon يبقى على `PULSE_INGEST_DRIVER=storage` (الافتراضي) ولا يحتاج `pulse:work`.

## 7. النسخ الاحتياطي والاستعادة

### 7.1 كيف يعمل
- مهمة `BackupDatabaseJob` (طابور `critical`) تُجدول يومياً الساعة 02:30 بتوقيت العمل (يغيّرها `BACKUP_SCHEDULE_AT`) عبر `backup:run`، وتنفّذ في سلسلة واحدة: `mysqldump --single-transaction` ثم `gzip` ثم `age` ثم `rclone rcat`. لا يُكتب شيء غير مشفّر على القرص أبداً (لا ملف مؤقت ولا `tee`)، وفشل أي مرحلة يُفشل المهمة فتظهر Job فاشلة في Horizon بعد 3 محاولات.
- اسم الكائن `aijtimaeia-<UTC>.sql.gz.age`. يُحتفظ بأحدث 30 كائناً (`BACKUP_RETENTION`، لا أقل من 30)، ولا يُحذف القديم إلا بعد نجاح رفع الجديد. كائن ناقص من نسخة فاشلة يُحذف.
- مهمة `queue:prune-failed --hours=720` مجدولة يومياً الساعة 03:30.
- تشغيل يدوي: `docker compose ... exec scheduler php artisan backup:run` (يضعها في الطابور) أو `--sync` (فوراً، لتجربة الاستعادة).
- لا تُسجَّل بيانات شخصية: يُسجَّل فقط اسم الكائن وعدد البايتات والمدة.

### 7.2 الإعداد (في `/opt/aijtimaeia/.env` على الخادم فقط)
| المتغير | ملاحظة |
|---|---|
| `BACKUP_RCLONE_REMOTE` | `<اسم_الوجهة>:<المسار>` مثل `offsite:aijtimaeia-backups` |
| `BACKUP_AGE_RECIPIENT` | المفتاح العام `age1...` |
| `RCLONE_CONFIG_<الاسم>_*` | تعريف الوجهة بمتغيرات rclone، الاسم بحروف كبيرة |

لا يُكتب مزوّد محدد في الكود. أمثلة (قيم وهمية، اكتب قيمك على الخادم فقط):
```bash
# S3 متوافق
BACKUP_RCLONE_REMOTE=offsite:example-bucket/aijtimaeia
RCLONE_CONFIG_OFFSITE_TYPE=s3
RCLONE_CONFIG_OFFSITE_PROVIDER=Other
RCLONE_CONFIG_OFFSITE_ENDPOINT=https://s3.example.invalid
RCLONE_CONFIG_OFFSITE_ACCESS_KEY_ID=<access-key>
RCLONE_CONFIG_OFFSITE_SECRET_ACCESS_KEY=<secret-key>

# SFTP
BACKUP_RCLONE_REMOTE=offsite:/backups/aijtimaeia
RCLONE_CONFIG_OFFSITE_TYPE=sftp
RCLONE_CONFIG_OFFSITE_HOST=backup.example.invalid
RCLONE_CONFIG_OFFSITE_USER=<user>
RCLONE_CONFIG_OFFSITE_KEY_FILE=<مسار مفتاح SSH داخل الحاوية>
```
أنشئ زوج المفاتيح على جهاز الإدارة لا على الخادم: `age-keygen -o backup-key.txt`، وضع السطر `# public key: age1...` في `BACKUP_AGE_RECIPIENT`. **المفتاح الخاص (الملف كله) يُحفظ خارج الخادم دائماً: نسختان غير متصلتين بالشبكة في مكانين مختلفين** (مثلاً مدير كلمات مرور مشفّر وقرص USB في خزنة). فقدانه يعني أن كل النسخ غير قابلة للاسترجاع.

بعد تغيير `.env` أعد إنشاء الحاويات: `docker/server/deploy.sh <الوسم>`. ثم نفّذ `backup:run --sync` مرة وتأكد أن الكائن ظهر في الوجهة.

### 7.3 الاسترجاع
على جهاز يحوي المفتاح الخاص وأدوات `rclone` و`age` وعميل MySQL (جهاز الإدارة أو خادم تجريبي، وليس خادم الإنتاج)، وبنفس متغيرات `RCLONE_CONFIG_*`:
```bash
export MYSQL_PWD=<root-password-of-the-target>
scripts/restore-backup.sh --latest offsite:aijtimaeia-backups --identity backup-key.txt \
    --database aijtimaeia_restore --host 127.0.0.1 --user root
```
- `--object <remote:path/name>` بدل `--latest` لاختيار نسخة بعينها.
- السكربت يرفض قاعدة فيها جداول إلا مع `--force`.
- في النهاية يطبع عدد الصفوف لكل جدول؛ قارنه بالأصل (نفس الاستعلام `SELECT COUNT(*)` لكل جدول).
- لاستبدال قاعدة الإنتاج بعد كارثة: أوقف `app` و`horizon` و`scheduler` و`pulse`، استرجع إلى قاعدة جديدة، تحقق من الأعداد، ثم وجّه `DB_DATABASE` إليها أو انقل محتواها، وأعد التشغيل.

### 7.4 تجربة الاسترجاع قبل الإطلاق (المطلوب: أقل من 4 ساعات)
1. سجّل وقت البدء. شغّل `backup:run --sync` على الإنتاج (أو الخادم التجريبي ببيانات تجريبية) وتأكد من ظهور كائن جديد مشفّر في الوجهة.
2. على خادم تجريبي نظيف: ثبّت `rclone` و`age` وMySQL 8.4، وضع `RCLONE_CONFIG_*`، وانسخ المفتاح الخاص من مخزنه غير المتصل.
3. نفّذ `scripts/restore-backup.sh` كما في 7.3 وسجّل الزمن.
4. قارن أعداد الصفوف لكل جدول مع الأصل (يجب أن تتطابق).
5. شغّل التطبيق على القاعدة المسترجعة وافتح شاشة البحث وتأكد من ظهور البيانات.
6. تحقق أن كائنات الأيام السابقة موجودة وأن الاحتفاظ لا يتجاوز 30.
7. تحقق أثناء تشغيل النسخ أنه لا ملف `*.sql*` على الخادم: `docker compose ... exec scheduler find /tmp /var/www/html/storage -name '*.sql*'` (يجب ألا يُرجع شيئاً). يفحص CI هذا آلياً أيضاً.
8. سجّل الزمن الكلي في تذكرة الإطلاق (الحد 4 ساعات).

يفحص CI (مهمة `compose-smoke`) الدورة كاملة بمفتاح مؤقت ووجهة مجلد محلي: نسخ، رأس age، عدم وجود dump، استرجاع إلى قاعدة جديدة، تطابق الأعداد.

لا تنفّذ migration على بيانات حقيقية قبل وجود نسخة (`backup:run --sync`).

## 8. ما يحتاج الخادم الحقيقي للتحقق
- فحص المنافذ من خارج الخادم (المفتوح 80 و443 فقط، وSSH لعناوين الإدارة فقط).
- HTTPS بشهادة صالحة وتحويل HTTP إلى HTTPS.
- تجربة الرجوع لوسم سابق مرة واحدة.
- تشفير القرص عند المزوّد.
- النسخ الاحتياطي الفعلي إلى الوجهة الحقيقية، وظهور كائن جديد كل يوم، وتجربة الاسترجاع الكاملة على خادم تجريبي (القسم 7.4).

## 9. نقل البيانات الحقيقية من الجهاز المحلي (مرة واحدة)
الاستيراد الحقيقي (`php artisan persons:import`) يُنفَّذ على الجهاز المحلي فقط وبطلب صريح، ومخرجاته أرقام إجمالية فقط. ملفات الإكسيل **لا تغادر الجهاز المحلي أبداً**؛ ما ينتقل إلى الخادم هو dump مشفّر لقاعدة البيانات فقط. لا يُكتب شيء غير مشفّر على القرص في أي مرحلة.

### 9.1 على الجهاز المحلي
المتطلبات: `mysqldump` و`mysql` و`gzip` و`age`. المفتاح العام هو نفسه `BACKUP_AGE_RECIPIENT` المستعمل في النسخ اليومية، فيفك المفتاح الخاص نفسه الـ dump وكل النسخ.
```bash
export MYSQL_PWD=<local-mysql-password>
scripts/transfer-dump.sh --database <local_database> --recipient <age1...> \
    --output <folder>/transfer.sql.gz.age > local-counts.txt
```
- السكربت يمرّر `mysqldump --single-transaction` عبر `gzip` ثم `age` إلى ملف واحد، ويرفض العمل إن كان الملف الناتج موجوداً (لا يستبدل شيئاً)، ويحذف الملف الناقص عند الفشل.
- في النهاية يطبع عدد صفوف كل جدول (`COUNT(*)`) إلى `local-counts.txt`. الملف أعداد فقط لا بيانات.
- نفّذه بعد انتهاء الاستيراد وتوقف أي كتابة على القاعدة المحلية.

### 9.2 النقل عبر SSH
```bash
scp <folder>/transfer.sql.gz.age <user>@<server>:<restore-folder>/
```
اسم الخادم والمستخدم والمسارات تُعطى من سطر الأوامر ولا تُكتب في المستودع. لا ينتقل المفتاح الخاص إلى الخادم أبداً.

### 9.3 الاسترجاع
على جهاز يحوي المفتاح الخاص (وليس خادم الإنتاج، انظر 7.3). `rclone` يقبل مساراً محلياً، فيصلح `scripts/restore-backup.sh --object` للملف المنقول دون سكربت إضافي:
```bash
export MYSQL_PWD=<target-mysql-password>
scripts/restore-backup.sh --object <restore-folder>/transfer.sql.gz.age --identity <backup-key.txt> \
    --database <new_database> --host <db-host> --user <db-user> | tee server-counts.txt
```
إن كان الاسترجاع على خادم الإنتاج نفسه فأوقف `app` و`horizon` و`scheduler` و`pulse` أولاً واسترجع إلى قاعدة جديدة، ثم اتبع آخر فقرة من 7.3. خذ نسخة `backup:run --sync` قبل أي تبديل. بعد الاسترجاع أنشئ السوبر أدمن بـ `php artisan users:create-super-admin` ثم المستخدمين حسب الأدوار.

### 9.4 مقارنة الأعداد
قارن ما طبعه السكربتان (نفس الاستعلام في الجهتين):
```bash
diff <(grep -P '^[a-z0-9_]+\t[0-9]+$' local-counts.txt | sort) <(grep -P '^[a-z0-9_]+\t[0-9]+$' server-counts.txt | sort)
```
يجب ألا يظهر أي فرق. وقارن الإجماليات بأهداف `docs/DATA_MODEL.md` (6.14). اختلاف أي جدول يعني إيقاف العملية وإعادة النقل، لا إصلاحاً يدوياً.

### 9.5 الحذف
بعد تطابق الأعداد واستلام النظام:
1. على الخادم: احذف الملف المشفّر بـ `shred -u <restore-folder>/transfer.sql.gz.age` (أو `rm` إن كان القرص مشفّراً عند المزوّد).
2. على الجهاز المحلي: احذف الملف نفسه، وأي نسخة منه على وسائط خارجية.
3. اترك ملفات الإكسيل المصدر على الجهاز المحلي وفي مخزنها الأصلي، ولا تنسخها لأي مكان.

### 9.6 التحقق من عدم بقاء شيء على الخادم
```bash
scripts/server-leftover-check.sh --exclude <app-path>/vendor <app-path> <home-path> <restore-folder>
```
يبحث عن `*.xlsx` و`*.xls` و`*.csv` و`*.sql` و`*.sql.gz` و`*.dump`، وعن أي ملف `.gz` يبدأ محتواه كـ dump. يطبع المسارات فقط ويخرج بالرمز 1 إن وجد شيئاً (0 إن كان نظيفاً). نتيجته النظيفة شرط قبول المهمة. أعد تشغيله بعد حذف الملف المشفّر.

### 9.7 اختبار السكربتات في CI
مهمة `transfer-scripts` تنفّذ `scripts/test-transfer-dump.sh` على MySQL مؤقت ببيانات وهمية: dump وتشفير بمفتاح age مؤقت، استرجاع بـ `restore-backup.sh` إلى قاعدة جديدة، مقارنة الأعداد، واختبار ماسح الملفات المتبقية.

مهمة `deploy-script` تنفّذ `scripts/test-deploy-script.sh`: يشغَّل `deploy.sh` مع `docker` وهمي على PATH ويُتحقق من تمرير ملفي البيئة وملف compose كوسائط منفصلة، ومن مسار الرجوع، وبقاء حالة `.deploy.env` عند فشل `up`، ورفض الأسرار الفارغة، وتنظيف أحجام `public` القديمة.

### 9.8 بعد أول نشر (يسجَّل هنا)
- لوحة Pulse تعمل.
- لا استعلام بطيء في slow log للاستعلامات الرئيسية (البحث، الفلاتر، الاعتماد، التقارير).
- تاريخ النقل وأعداد الجداول (أرقام فقط) وتاريخ حذف الملف المشفّر من الجهتين.

## 10. الرابط العام لطلبات الأعضاء (نطاق ثانٍ)
1. أضف سجل DNS للنطاق الثاني يشير إلى عنوان الخادم نفسه، وضعه في `INTAKE_DOMAIN` في `/opt/aijtimaeia/.env`، ثم أعد إنشاء حاوية caddy (`up -d`): تطلب Caddy شهادة له تلقائياً (المنفذان 80 و443 مفتوحان أصلاً).
2. يمرّر Caddy على هذا النطاق المسارات `/` و`/verify` و`/request` و`/done` و`/letterhead` و`/build/*` فقط؛ غيرها 404 قبل الوصول إلى PHP. والتطبيق نفسه يرفض مساراته الداخلية على هذا النطاق ويرفض مسارات الرابط العام على النطاق الرئيسي.
3. اترك `SESSION_DOMAIN` فارغاً: جلسة الرابط العام لا تُشارك مع النظام الداخلي.
4. فراغ `INTAKE_DOMAIN` يعني الرابط مغلقاً: لا تُسجَّل المسارات في Laravel، ويجيب موقع Caddy الثاني على اسم محجوز لا يطلبه أحد.
5. **عزل الرابط العام عن النظام:** الصفحات تذهب إلى مجمّع PHP-FPM خاص (`docker/php/zz-intake.conf`، المنفذ 9001، ثابت 3 عمّال، مهلة طلب 20 ثانية، `post_max_size` 128K، بلا رفع ملفات)، والنظام الداخلي يبقى على 9000. في Caddy: مهلة رأس الطلب 10 ثوانٍ ومهلة جسمه 60 ثانية لكل المواقع (مهلة التصدير مهلة استجابة من الخادم الخلفي فلا تتأثر)، وسقف رأس الطلب 32KB، وجسم الطلب على هذا النطاق 128KB كحد أقصى. `/build/*` يخدمه Caddy وحده وإن غاب الملف فـ 404 دون المرور بـ PHP؛ وما عدا المسارات المعدّدة بطرقها (GET لـ `/` و`/letterhead` و`/request` و`/done`، وPOST لـ `/verify` و`/request`) فـ 404 من Caddy. `REDIS_CONNECT_TIMEOUT` (2 ثانية) مهلة الاتصال بـ Redis فقط، ولا مهلة قراءة كي تعمل قراءات الطابور المحجوبة.
6. **الحدود:** تُحسب بعنوان العميل الحقيقي (`REMOTE_ADDR` من Caddy)، وعناوين IPv6 بأول 64 بتاً. لا `trustProxies` عمداً: إن وُضع CDN أمام الخادم فاضبط `trusted_proxies` في Caddy أولاً. حدّ إضافي لكل رقم هوية (HMAC بلا الرقم) 5 فشل في الساعة (`INTAKE_FAILED_PER_ID_HOUR`)، وتحذير في السجل بعدد فقط عند تجاوز `INTAKE_FAILED_ALERT_PER_HOUR` فشلاً في الساعة. حد فشل لكل مصدر (العنوان، وأول 64 بتاً لـ IPv6) 20 في الساعة مهما كانت الهوية (`INTAKE_FAILED_PER_SOURCE_HOUR`)، وفشل الهوية يُعدّ حين توجد التذكرة فقط. طول رقم التذكرة الجديدة من `INTAKE_CODE_DIGITS` (10 افتراضياً ولا يقل عن 8، والتذاكر الصادرة بـ 8 تبقى صالحة)، والصفحة العامة وصفحة التذاكر الإدارية والتصدير تأخذ الطول من الخادم، فلا يلزم تغيير في الواجهة. لا تذاكر في الإنتاج بعد، فلا ترحيل بيانات.
7. صورة الترويسة تُقدَّم من إعدادات الكتاب (لا نسخة منها في المستودع)؛ إن لم تُضبط تُحذف من الصفحة.
