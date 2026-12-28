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
   يضبط: SSH بمفتاح فقط ودون root، وUFW (يسمح بـ 80 و443 للجميع، وSSH لعناوين الإدارة، أو لكل العناوين بمفتاح فقط عند `ADMIN_IPS="0.0.0.0/0 ::/0"`)، وfail2ban، والتحديثات الأمنية التلقائية، وتشديد sshd (بلا تمرير منافذ أو وكيل أو X11، وفصل الجلسات الخاملة بـ `ClientAliveInterval 300`/`ClientAliveCountMax 2`، وخوارزميات MAC من نوع etm فقط)، ودمج `/etc/docker/daemon.json`، وإعداد journald، ومؤقّت تدوير سجل MySQL البطيء. أبقِ الجلسة مفتوحة وجرّب دخولاً جديداً قبل إغلاقها.

   يكتب السكربت إعدادات SSH في `/etc/ssh/sshd_config.d/00-hardening.conf` (وليس `99-`)، ويحذف `99-hardening.conf` القديم إن وُجد. السبب: sshd يعتمد **أول** قيمة يقرؤها لكل خيار، والملفات تُقرأ بترتيب الاسم، وصور Ubuntu السحابية تأتي بـ `50-cloud-init.conf` فيه `PasswordAuthentication yes`، فكان ملف `99-` يخسر وتبقى كلمة المرور مفعّلة. بعد إعادة التحميل يتحقق السكربت من الإعداد الفعلي عبر `sshd -T` (كلمة المرور وroot وkbd-interactive كلها `no`) ويتوقف برسالة واضحة إن لم يتحقق. يتحقق أيضاً بـ `sshd -t` قبل إعادة التحميل ويعيد الملفات القديمة إن رُفض الإعداد، وإعادة التحميل (reload) لا تقطع الجلسة الجارية. السكربت آمن عند إعادة تشغيله. ملاحظة: `AllowTcpForwarding no` يمنع أنفاق SSH (مثل ربط منفذ قاعدة البيانات)؛ استعمل `docker compose exec` بدلها.

   **النشر التلقائي (اختياري، يُنفَّذ بعد تثبيت Docker وإنشاء `.env`).** لا يتصل أي شيء بالخادم لينشر عليه: مؤقّت systemd على الخادم يسأل GitHub كل دقيقة عن رأس `main` ويسحب الصورة الجاهزة. المتغيران يُمرَّران معاً أو لا يُمرَّران، وإعادة تشغيل السكربت آمنة:
   ```bash
   sudo ADMIN_USER=deploy ADMIN_IPS="203.0.113.10 203.0.113.11" \
     AUTODEPLOY_IMAGE_REPO=ghcr.io/<المالك>/<المستودع> \
     AUTODEPLOY_SOURCE_REPO=<المالك>/<المستودع> \
     docker/server/harden.sh
   ```
   - `AUTODEPLOY_IMAGE_REPO`: بأحرف صغيرة، وهو الصورة الوحيدة التي يستطيع النشر التلقائي تشغيلها. `AUTODEPLOY_SOURCE_REPO`: المستودع الذي يُقرأ منه رأس `main` وتُنزَّل منه ملفات `docker/` لذلك الـ commit. المستودع عام فلا توكن ولا كلمة مرور في أي مكان.
   - يثبّت السكربت `/usr/local/sbin/aijtimaeia-autodeploy` و`/usr/local/sbin/aijtimaeia-deploy-commit` و`/usr/local/lib/aijtimaeia/autodeploy-common.sh`، ويكتب `/etc/aijtimaeia-autodeploy.conf` (مسار التثبيت والصورة والمستودع، يملكه root ولا يحوي سراً)، ووحدتي systemd `aijtimaeia-autodeploy.service` (oneshot بصفة المستخدم الإداري مع تقييد صلاحيات النظام) و`aijtimaeia-autodeploy.timer` (بعد الإقلاع بدقيقتين ثم كل دقيقة)، ويفعّل المؤقّت. كما يثبّت `jq` و`git` و`curl`.
   - **كل تشغيل يُغلق مسار SSH القديم (حساب `ci-deploy`)** إن كان موجوداً: يحذف ملف المفتاح وملف `99-ci-deploy.conf` وملف `sudoers` والسكربتين `/usr/local/sbin/ci-deploy*` و`/etc/ci-deploy.conf` (سجل اسم الحساب)، ويقفل الحساب (`usermod --lock --expiredate 1` وصَدفة `nologin`) دون حذفه ليبقى اسمه في السجلات. بعدها يحوي `AllowUsers` المستخدم الإداري وحده. لا يمسّ السكربت حساب الإدارة ولا root حتى لو ذُكرا في السجل.
   - **عناوين الإدارة.** `ADMIN_IPS` عناوين محددة، أو `"0.0.0.0/0 ::/0"` لقبول الدخول بالمفتاح من أي عنوان (قرار المالك 2026-12-10 لأن عنوانه متغيّر). في الحالة الثانية يبقى الدخول بمفتاح فقط (لا كلمة مرور ولا root)، ويفتح UFW منفذ SSH بقاعدة واحدة تشمل IPv4 وIPv6، ويكتب السكربت `AllowUsers deploy` دون قيد عنوان، ويبقى fail2ban مفعّلاً مع `MaxStartups 10:30:60` للحد من إغراق الاتصالات. مع عناوين محددة يكون `AllowUsers deploy@<ip>` وقاعدة UFW لكل عنوان.
   - في Ubuntu 24.04 يستمع `ssh.socket` على المنفذ: تغيير `Port` في ملف drop-in لا يكفيه `reload`، يلزم تعديل الـ socket (`systemctl edit ssh.socket` ثم `systemctl restart ssh.socket`). إبقاء المنفذ 22 لا يحتاج شيئاً.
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
| `APP_URL` | `https://<النطاق>` |
| `APP_DOMAIN` | النطاق الذي يوجّه سجل DNS إلى الخادم |
| `DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD` | يُنشأ مستخدم MySQL بهذه البيانات وصلاحياته على قاعدته فقط |
| `REDIS_PASSWORD` | كلمة مرور قوية عشوائية بلا علامات اقتباس أو شرطة مائلة عكسية أو مسافات (`openssl rand -hex 24`) |
| `INTAKE_TICKET_KEY` | مفتاح HMAC لأرقام تذاكر الطلبات، 32 حرفاً على الأقل ويُنشأ مرة واحدة: `php -r "echo bin2hex(random_bytes(32));"`. **لا يُغيَّر بعد توليد التذاكر**: تغييره يُبطل البحث عن كل تذكرة قائمة. يُحفظ نسخة منه خارج الخادم، وبدونه يفشل توليد التذاكر والبحث بخطأ صريح |
| `INTAKE_TICKET_KEY` (ملاحظة) | تُولَّد التذاكر على الخادم الإنتاجي وحده، ولا تُولَّد أبداً على نسخة محلية من البيانات: التذكرة المصنوعة بمفتاح آخر لا تطابق هنا ولا يُعثر عليها |
| `INTAKE_TICKET_DAYS` | اختياري، 30 افتراضياً: عمر التذكرة بالأيام |
| `INTAKE_DOMAIN` | اختياري، فارغ افتراضياً: اسم النطاق الثاني للرابط العام لطلبات الأعضاء (مثل `<اسم-النطاق-الثاني>` يشير سجل DNS له إلى الخادم نفسه). فارغ = الرابط العام مغلق ولا تُسجَّل مساره. يمرّره `compose.prod.yml` إلى Caddy الذي يطلب له شهادة تلقائياً. اترك `SESSION_DOMAIN` فارغاً حتى لا تُشارك الجلسة بين النطاقين |
| `WEB_BIND_IP` | اختياري، فارغ افتراضياً: عنوان الخادم العام الذي تستمع عليه خدمة الويب (80 و443). يلزم إذا كان برنامج آخر على الخادم يحجز المنفذ 443 على عنوان له (مثل شبكة خاصة)، وإلا فشل تشغيل caddy ووقف الموقع بعد النشر |
| `INTAKE_MAX_FAILED_ATTEMPTS`, `INTAKE_VERIFIED_MINUTES` | اختياري: عدد الهويات الخاطئة قبل إلغاء التذكرة (3)، وعمر حالة التحقق في الجلسة بالدقائق (30) |
| `INTAKE_VERIFY_PER_IP`, `INTAKE_SUBMIT_PER_IP`, `INTAKE_VERIFY_GLOBAL`, `INTAKE_REQUESTS_PER_IP`, `INTAKE_REQUESTS_GLOBAL` | اختياري: حدود الدقيقة للتحقق والطلبات العامة لكل IP وللنظام كله (10 و60 و60 و300 بالترتيب المذكور) |

يرفض `deploy.sh` النشر إذا كان `APP_KEY` أو `DB_PASSWORD` أو `REDIS_PASSWORD` أو `APP_BUSINESS_TIMEZONE` فارغاً أو `null` أو احتوت كلمة مرور Redis على رموز غير مسموحة، ولا يطبع القيم. مستوى السجل في الإنتاج `warning` دائماً (`PROD_LOG_LEVEL` لتغييره)؛ قيمة `LOG_LEVEL` في `.env` تُتجاهل.

#### حدود الذاكرة وعدد العمّال (خادم 8 GB)
كل خدمة لها `mem_limit` في `docker/compose.prod.yml` وتُضبط من `.env`: `MYSQL_MEM_LIMIT` (1536m، و`innodb_buffer_pool_size` 896M في `docker/mysql/my.cnf`)، `REDIS_MEM_LIMIT` (256m)، `APP_MEM_LIMIT` (2560m)، `HORIZON_MEM_LIMIT` (512m)، `SCHEDULER_MEM_LIMIT` (256m)، `PULSE_MEM_LIMIT` (256m)، `PULSE_CHECK_MEM_LIMIT` (128m)، `CADDY_MEM_LIMIT` (128m). عدد عمّال PHP-FPM `FPM_MAX_CHILDREN` (الافتراضي 16، نحو 100 MB للعامل المشغول)، ولرابط الأعضاء العام مجمّع مستقل صغير `FPM_INTAKE_CHILDREN` (الافتراضي 3، المنفذ 9001) كي لا يستهلك فيضان عليه عمّال النظام. يحدّ Redis ذاكرته بـ `REDIS_MAXMEMORY` (الافتراضي 160mb تحت `REDIS_MEM_LIMIT` لتبقى مساحة لنسخ AOF) بسياسة `volatile-lru`: تُطرد عند الامتلاء المفاتيح ذات المدة فقط (الجلسات وعدّادات الحدود وكاشات TTL)، أما قوائم الطوابير والمفاتيح الدائمة فلا مدة لها فلا تُطرد. على خادم أكبر ارفع `FPM_MAX_CHILDREN` و`APP_MEM_LIMIT` معاً، وقِس بـ `docker stats` و`ps --no-headers -o rss -C php-fpm` داخل حاوية `app`. التصدير والـ PDF يبقيان بثّاً مع مهلات طويلة، لذلك لا تخفّض `APP_MEM_LIMIT` تحت 2g.

**حساب الذاكرة (خادم 8 GB):**

| البند | الحساب | الذاكرة |
|---|---|---|
| عمّال النظام | 16 × 100 MB (مشغول) | 1600 MB |
| عمّال الرابط العام | 3 × 50 MB | 150 MB |
| العامل الرئيسي وOPcache وJIT | | نحو 250 MB |
| **ذروة حاوية `app`** | | نحو 2000 MB، وسقفها 2560m يترك نحو 500 MB لذروة تصدير أو PDF |
| باقي الحاويات (سقوفها) | mysql 1536 + redis 256 + horizon 512 + scheduler 256 + pulse 256 + pulse-check 128 + caddy 128 | 3072 MB |
| **مجموع السقوف** | 2560 + 3072 | 5632 MB (نحو 5.5 GB) |
| المتبقي للنظام وذاكرة الملفات وdocker وsshd | 8192 − 5632 | نحو 2.5 GB |

القيمة القديمة (`FPM_MAX_CHILDREN=20` مع سقف 2g) كانت تتجاوز السقف عند ذروة مشغولة (20 × 100 + 3 × 50 + 33 > 2048)، فيقتل النواة عامل FPM. إن كانت قيمتها ما تزال في `.env` على الخادم فاحذرها أو اضبطها على 16، وأزل `APP_MEM_LIMIT=2g` ليسري الافتراضي الجديد. لكل خدمة أيضاً `pids_limit` (caddy 256، app 512، horizon 256، scheduler 128، pulse 128، pulse-check 64، mysql 512، redis 128، public-init 32) يوقف تفرّع عمليات منفلت قبل أن يستهلك الخادم.

كلمات المرور عشوائية وطويلة (`openssl rand -hex 24`). لا تُكتب في أي ملف داخل المستودع.
مستخدم root في MySQL له كلمة مرور عشوائية لا تُحفظ؛ التطبيق لا يحتاجه. للصيانة الاستثنائية استخدم `docker compose exec mysql` مع إعادة تهيئة موثقة من MySQL.

**كلمة root المولّدة في سجل الحاوية.** عند أول تشغيل على مجلد بيانات فارغ تطبع صورة MySQL كلمة root العشوائية في سجل الحاوية (`GENERATED ROOT PASSWORD`)، وبما أن السجلات تذهب إلى journald فقد تبقى هناك. بعد الإعداد الأول: (1) غيّر كلمة root إلى قيمة جديدة لا تُحفظ، أو اقفل الحساب: `ALTER USER 'root'@'localhost' PASSWORD EXPIRE;` من `docker compose exec mysql mysql -uroot -p`؛ (2) السطر القديم يبقى في journald حتى تنتهي مدة الاحتفاظ (شهر)، وتغيير الكلمة في الخطوة الأولى يُبطله؛ إن أردت مسحه فوراً فـ `sudo journalctl --rotate && sudo journalctl --vacuum-time=1s` يمسح كل السجلات المحفوظة (وليس هذه الحاوية وحدها)، ثم تأكد بـ `journalctl CONTAINER_TAG=aijtimaeia-mysql-1 | grep -i "ROOT PASSWORD"` أنه لا يُرجع شيئاً؛ (3) لا تضع كلمة root في `.env` ولا في أي ملف.

**root من أي مضيف.** يضبط compose الآن `MYSQL_ROOT_HOST=localhost`، لكنه لا يسري إلا على مجلد بيانات جديد. على الخادم القائم يوجد `root@'%'` ويُحذف يدوياً بموافقة المالك، بعد نسخة احتياطية وبكلمة root الحالية: `DROP USER IF EXISTS 'root'@'%'; FLUSH PRIVILEGES;` ثم `SELECT user, host FROM mysql.user;` وتأكد أن `root` لا يظهر إلا مع `localhost`.

### 1.4 الدخول إلى GHCR
لا حاجة له: صورة الإنتاج في GHCR قابلة للقراءة دون تسجيل دخول (المستودع عام)، والنشر التلقائي والنشر اليدوي يسحبانها بلا توكن. لا يُخزَّن أي توكن على الخادم.

### 1.5 لا أسرار نشر في GitHub
لا يتصل أي workflow بالخادم، فلا يوجد مفتاح SSH للنشر ولا `DEPLOY_HOST` ولا `DEPLOY_USER` ولا `DEPLOY_SSH_KEY` ولا `DEPLOY_KNOWN_HOSTS` ولا `DEPLOY_PORT`. إن كانت هذه الأسرار (وبيئة `production`) موجودة من الإعداد القديم فاحذفها من Settings على GitHub، واحذف مفتاح النشر العام من أي مكان سُجّل فيه. حساب `ci-deploy` على الخادم يُغلق بإعادة تشغيل `harden.sh` (القسم 1.1).

**لماذا هذا آمن (المستودع عام):**
- الخادم هو من يبدأ الاتصال: لا بوابة SSH مفتوحة للنشر، ولا توكن يُرسل إليه، ولا كود من مصدر خارجي يُنفَّذ إلا ملفات `docker/` لـ commit على `main`.
- لا يُنشر إلا رأس `main`: يقرؤه الخادم بـ `git ls-remote`، ويتحقق قبل أي تنزيل عبر `GET /repos/<المستودع>/compare/<sha>...heads/main` أن الـ commit سلف لـ `main` (`ahead` أو `identical` فقط؛ `diverged` و`behind` يُرفضان).
- لا يُنشر إلا commit نجحت اختباراته: صورة GHCR لا تُرفع إلا من `deploy.yml` بعد نجاح `composer test`، والخادم لا ينشر قبل أن توجد الصورة (`docker manifest inspect` دون تسجيل دخول). `ci.yml` لا يملك `packages: write` ولا يرفع صوراً، فلا تصل صورة من PR إلى GHCR. شرط المسار نفسه مضبوط بـ `github.ref == refs/heads/main`.
- الصورة والمستودع والمسار تأتي من `/etc/aijtimaeia-autodeploy.conf` فقط (يملكه root).
- المخاطرة المتبقية: من يستطيع الدمج في `main` يتحكم بما يُنشر خلال دقيقة دون خطوة موافقة (قرار المالك 2026-12-11)، وهذا هو المقصود من حماية الفرع والمراجعة قبل الدمج.

## 2. النشر

النشر **تلقائي بسحب الخادم**: الدمج في `main` هو النشر، ولا خطوة موافقة.
1. بعد الدمج يعمل workflow `Deploy` على `main`: يبني صورة الاختبار ويشغّل `composer test` داخلها، ثم يبني صورة الإنتاج ويرفعها إلى GHCR بوسم الـ commit الكامل. إن فشلت الاختبارات لا تُرفع صورة، فلا يُنشر ذلك الـ commit.
2. على الخادم يشغّل المؤقّت `aijtimaeia-autodeploy.timer` السكربت `aijtimaeia-autodeploy` كل دقيقة. يأخذ قفلاً غير حابس (إن كان نشر آخر يعمل يخرج بصمت)، ويقرأ رأس `main` بـ `git ls-remote`، ويخرج بصمت إن كان هو آخر commit عالجه (الملف `/opt/aijtimaeia/.autodeploy.sha`)، أو إن لم تُرفع صورته بعد (البناء ما زال يعمل أو فشل). عند وجود الصورة يستدعي `aijtimaeia-deploy-commit <sha>` الذي يتحقق أن الـ commit على `main`، وينزّل ملفات `docker/` لذلك الـ commit ويبدّلها بمجلد `docker/` القديم، ثم يشغّل `docker/server/deploy.sh <الوسم> <الصورة>` الذي يسحب الصورة ويشغّل المجموعة وينتظر أن تصبح كل الخدمات سليمة. تُحفظ نسخة `docker/` السابقة في `.docker.prev` حتى ينجح `deploy.sh`؛ وإن فشل أُعيدت.
3. يُسجَّل الـ commit في `.autodeploy.sha` بعد كل محاولة وصلت إلى حكم، ناجحة أو فاشلة (بما فيها فشل `deploy.sh` نفسه، ورفض الـ commit لأنه ليس على `main`، ورفض أرشيف فيه روابط)، فلا يُعاد نشر إصدار معطوب كل دقيقة. الإصلاح يأتي بدمج جديد. **الاستثناء:** فشل مؤقت قبل أن يبدأ `deploy.sh` (انقطاع شبكة، خطأ 5xx من GitHub، تجاوز حد الطلبات المجهولة 60 في الساعة، فشل تنزيل الأرشيف) ينتهي `aijtimaeia-deploy-commit` فيه بالرمز 75 فلا يُسجَّل الـ commit ويُكتب `result=retry-later` ويعيد المؤقّت المحاولة في الدقيقة التالية.
4. إن فشلت اختبارات آخر commit على `main` فلا تُرفع له صورة ولا يُنشر شيء حتى يجتاز commit أحدث الاختبارات. يكتب المؤقّت سطراً واحداً لكل commit ينتظر صورته (`result=waiting`) كي يظهر في `journalctl` أن البناء فشل أو أن الحزمة خاصة.
5. **يجب أن تبقى حزمة GHCR عامة (Public)** (Packages > الحزمة > Package settings > Change visibility) لأن الخادم يسحبها دون تسجيل دخول؛ إن صارت خاصة سيظهر `result=waiting` لكل commit ولن يُنشر شيء.

الزمن المتوقع: بناء CI (دقائق) ثم حتى دقيقة للخادم.

**المراقبة:**
```bash
journalctl -u aijtimaeia-autodeploy -f          # سطر نتيجة لكل محاولة: sha=<..> result=exit-<رمز>
tail -n 100 /opt/aijtimaeia/.autodeploy.log     # خرج آخر نشر كاملاً (صلاحية 600)
systemctl list-timers aijtimaeia-autodeploy.timer
cat /opt/aijtimaeia/.autodeploy.sha /opt/aijtimaeia/.deploy.env
```

**إيقاف النشر التلقائي مؤقتاً (مثلاً أثناء صيانة):**
```bash
sudo systemctl disable --now aijtimaeia-autodeploy.timer
# للاستئناف:
sudo systemctl enable --now aijtimaeia-autodeploy.timer
```
عند الاستئناف ينشر المؤقّت رأس `main` إن كان قد تغيّر منذ آخر commit سُجّل.

النشر اليدوي من الخادم (مثلاً بعد انقطاع GitHub):
```bash
cd /opt/aijtimaeia && docker/server/deploy.sh <الوسم> ghcr.io/<المالك>/<المستودع>
```
**لا يعمل الـ migration تلقائياً أبداً**: لا المؤقّت ولا `deploy.sh` ولا أي workflow يشغّله؛ هو خطوة يدوية واعية (القسم 3).

## 3. الـ Migration (خطوة منفصلة وواعية)

1. خذ نسخة احتياطية أولاً (انظر قسم النسخ الاحتياطي).
2. معاينة: `docker/server/migrate.sh --pretend`
3. تنفيذ: `docker/server/migrate.sh` (يشغّل `php artisan migrate --force` داخل حاوية `app`).

**الأسماء الأخرى (#385):** الـ migration `2026_12_24_200001_add_other_names_to_persons_table` يضيف عمودين فارغين ويستبدل فهرس FULLTEXT بآخر على العمودين في أمر ALTER واحد (بناء الفهرس على نحو 100 ألف شخص يحجب الكتابة على `persons` ثوانيَ معدودة). نفّذه فور نشر الكود الجديد مباشرة: الكود القديم يبحث بالاسم بفهرس لم يعد موجوداً، والجديد يحتاج العمودين. بعده شغّل أمر التعبئة، أولاً تجريبياً ثم فعلياً، داخل `app`:
```bash
docker/server/migrate.sh
docker compose ... exec app php artisan persons:fill-other-names --dry-run
docker compose ... exec app php artisan persons:fill-other-names
```
الأمر يطبع أرقاماً إجمالية فقط، ويُعاد بأمان، ويكتب قيد تدقيق واحداً ويرفع `data_version` فتنتهي نتائج البحث المخزّنة. ولا يُنفَّذ على الخادم إلا بموافقة المالك.

**إعادة بناء فهرس الاسم إن خرج عن التزامن (#385):** إن وُجد أشخاص لا يظهرون في البحث بالاسم رغم سلامة أعمدتهم، يُبنى فهرس جديد ثم يُستبدل بالقديم (يحجب الكتابة على `persons` ثوانيَ معدودة، فنفّذه خارج وقت الذروة):
```sql
ALTER TABLE persons ADD FULLTEXT INDEX ft_persons_names_new (search_name, other_search_names);
ALTER TABLE persons DROP INDEX ft_persons_names, RENAME INDEX ft_persons_names_new TO ft_persons_names;
```
لا تحذف الفهرس وتضف نفس الاسم في أمر ALTER واحد: لا يُعاد بناؤه ولا يتغيّر شيء. ولا يُنفَّذ هذا على الخادم إلا بموافقة صريحة.

**الكشوفات المحفوظة (#432):** migration-ان إضافيان لا يلمسان جدولاً موجوداً، ولكل منهما وقته:
1. `2026_12_26_100001_create_saved_lists_tables` يُنفَّذ **قبل الدمج**. صفحة الشخص ونموذج دراسة الحالة يقرآن `saved_list_rows`، والنشر تلقائي بعد الدمج، فبدون الجدول يردان 500 إلى أن يُنفَّذ. يُمرَّر ملفه وحده من نسخة الفرع إلى الحاوية العاملة، ويسجّله Laravel باسم الملف فلا يُعاد بعد النشر:
```bash
M=2026_12_26_100001_create_saved_lists_tables.php
ssh <الخادم> "cd /opt/aijtimaeia && docker compose ... exec -T app sh -c 'cat > /tmp/$M && php artisan migrate --force --realpath --path=/tmp/$M --pretend && rm -f /tmp/$M'" < database/migrations/$M
```
تُراجع المعاينة، ثم يُعاد الأمر نفسه بلا `--pretend`. المفاتيح الأجنبية تقفل `users` و`persons` لحظة، ولا ينتظر هذا القفل أكثر من 5 ثوانٍ: إن كان استعلام طويل يعمل يفشل التنفيذ بدل أن يوقف الموقع. وإن توقف في منتصفه: بعد التأكد أن الجداول الجديدة فارغة تُحذف بالترتيب `saved_list_rows` ثم `saved_list_files` ثم `saved_lists`، ويُعاد التنفيذ.
2. `2026_12_26_100002_add_saved_lists_permissions` بعد النشر بالطريقة المعتادة (`migrate.sh`)، لأن الكود القديم لا يعرف الصلاحيتين. إلى أن يُنفَّذ لا يدخل القسم إلا المدير الأعلى.

للرجوع إلى نسخة أقدم من #432 تُزال الصلاحيتان أولاً والنسخة الجديدة ما زالت تعمل، وإلا فشلت صفحات من يحملهما. الجداول تبقى، فالكود القديم لا يقرؤها:
```bash
docker compose ... exec -T app php artisan migrate:rollback --path=database/migrations/2026_12_26_100002_add_saved_lists_permissions.php --force
```
يعمل هذا ما دام في آخر دفعة migrations، وإلا يُحذف سطرا الصلاحيتين من `permissions` ثم يُنفَّذ `permission:cache-reset`.

ولا يُنفَّذ شيء من هذا على الخادم إلا بموافقة المالك.

**الكشوفات المحفوظة بلا أنواع:** migration-ان، ولكل منهما وقته:
1. `2026_12_28_100001_widen_saved_list_tables` إضافي، يُنفَّذ **قبل الدمج** بالطريقة نفسها أعلاه (معاينة `--pretend` ثم التنفيذ). الكود القديم يعمل معه، والجديد يحتاج أعمدته.
2. `2026_12_28_100002_drop_saved_list_kind` يُنفَّذ **بعد** تشغيل الكود الجديد بالطريقة المعتادة (`migrate.sh`)، لأن الكود القديم يقرأ العمود.

ترتيب النشر عند حذف أعمدة: يُنشر الكود الجديد أولاً (يعمل مع وجود الأعمدة ودونها)، ثم يُنفَّذ الـ migration؛ مثل `2026_12_24_100004_drop_two_factor_columns_from_users`.

## 4. الرجوع إلى نسخة سابقة

الرجوع = نشر وسم أقدم من الخادم (لا بناء ولا رفع): `docker/server/deploy.sh <الـ sha الكامل القديم>` (الصورة تُقرأ من `.deploy.env`). يُحفظ الوسم السابق في `/opt/aijtimaeia/.deploy.env` (`PREVIOUS_IMAGE_TAG`). المؤقّت **لا يلغي الرجوع اليدوي**: لا يتحرك إلا حين يتغيّر رأس `main` عمّا سجّله في `.autodeploy.sha`، فيبقى الوسم القديم حتى الدمج التالي. للتأكد من عدم تدخل المؤقّت أثناء العمل أوقفه أولاً (القسم 2).
ملاحظات: الـ migrations لا تُعاد للخلف تلقائياً؛ إذا غيّرت النسخة الجديدة المخطط فاستعد النسخة الاحتياطية أو اكتب migration عكسي قبل الرجوع. حجم `public` مرتبط بالوسم فيرجع معه ملف assets الصحيح. بعد نجاح كل نشر يحذف `deploy.sh` أحجام `public` لكل وسم غير الحالي والسابق.

مجلد `public` يملؤه من الصورة مرة واحدة service قصير العمر اسمه `public-init` (الوحيد الذي يركّبه للكتابة)، ثم يركّبه `app` و`caddy` للقراءة فقط (`:ro`)، فلا يستطيع أحد كتابة ملف `.php` فيه ليُنفَّذ. `horizon` و`scheduler` لا يركّبانه. يفحص CI ذلك في `compose-smoke`. ملف الـ service worker (`sw.js`) يولّده `vite-plugin-pwa` في `public/` لا في `public/build`، لذلك ينسخه `Dockerfile` صراحة إلى مرحلة `prod`؛ ويقدّمه Caddy بـ `Cache-Control: no-cache` ليلتقط المتصفح التحديثات، ويفحص `compose-smoke` أنه يرجع 200 بنوع JavaScript. لا يُستخدم `read_only` على الجذر في `app` لأن Laravel وmPDF يكتبان في `storage` و`/tmp`؛ يُستخدم في `caddy` و`redis` (مساراتهما كلها أحجام أو tmpfs). كلمة مرور Redis تُكتب في ملف إعداد على tmpfs عند الإقلاع فلا تظهر في `ps`.

## 5. النقل إلى خادم جديد
1. جهّز الخادم الجديد (القسم 1) واستنسخ `/opt/aijtimaeia/.env` بالاحتفاظ بنفس `APP_KEY` (ضروري لفك المشفّر).
2. خذ نسخة احتياطية من القديم واستعدها على الجديد (انظر قسم النسخ الاحتياطي).
3. انشر آخر وسم بـ `deploy.sh`، ثم تحقق من `https://<النطاق>/up`.
4. بدّل سجل DNS (خفّض TTL قبل ذلك بيوم)، وراقب الشهادة.
5. أوقف القديم بعد التأكد، وامسح بياناته بأمان.

## 6. التشغيل اليومي
- الحالة: `docker compose --env-file .env --env-file .deploy.env -f docker/compose.prod.yml ps`
- اللوجات تذهب إلى journald (برنامج التشغيل `journald` ووسم `CONTAINER_TAG` = اسم الحاوية)، فتبقى بعد كل نشر يعيد إنشاء الحاويات. القراءة: `journalctl CONTAINER_TAG=aijtimaeia-app-1 --since "1 hour ago"` (الأسماء: `aijtimaeia-<الخدمة>-1` لـ caddy وapp وhorizon وscheduler وpulse وpulse-check وmysql وredis)، ولا يزال `docker compose ... logs --tail=100 app` يعمل. يضبط `harden.sh` journald ليحفظ على القرص بسقف 1G ومدة شهر (`/etc/systemd/journald.conf.d/aijtimaeia.conf`). يحتاج المستخدم الإداري إلى مجموعة `systemd-journal` أو `sudo` لقراءة سجلات غيره.
- مفاتيح Docker العامة في `/etc/docker/daemon.json` يدمجها `harden.sh` دون مسح ما فيه: `live-restore` وتدوير سجل json-file وno-new-privileges. لا يعيد تشغيل docker إلا إن تغيّر الملف فعلاً، ويطبع تحذيراً واضحاً؛ شغّله في وقت هادئ، أو مع `SKIP_DOCKER_RESTART=1` ثم أعد تشغيل docker يدوياً لاحقاً.
- بطاقة الخوادم في Pulse تغذّيها خدمة `pulse-check` (`php artisan pulse:check`)، ولا تحتاج إعداداً.
- بعد كل نشر ناجح يحذف `deploy.sh` صور التطبيق القديمة (`$APP_IMAGE_REPO:<tag>`) وأحجام `aijtimaeia_public_<tag>` القديمة ويُبقي الوسم الحالي والسابق فقط (للرجوع). لا يستعمل `--force`، فما تستعمله حاوية لا يُحذف ويُبلَّغ عنه فقط.
- الشبكات: `backend` داخلية فقط (mysql وredis عليها وحدها)، و`edge` لـ caddy وapp، و`egress` شبكة خارجية للخروج فقط تنضم إليها حاوية `horizon` وحدها لأن مهمة النسخ الاحتياطي (طابور `critical`) تعمل فيها وترفع إلى وجهة rclone.
- سجل MySQL البطيء `slow.log` يحوي نص SQL (قد يتضمن أسماء أو هويات بحث)، فهو بصلاحية 600 لمستخدم `mysql` ويُدوَّر بـ `docker/server/rotate-slow-log.sh` (نسخ ثم تفريغ، 7 نسخ). يعمل بعد كل نشر، ويثبّت `harden.sh` مؤقّت systemd يومياً الساعة 03:00 (`aijtimaeia-rotate-slow-log.timer`، شغّله بصفة المستخدم الإداري؛ تحقق بـ `systemctl list-timers aijtimaeia-rotate-slow-log.timer`). لا يُرسل الملف خارج الخادم، ويفحصه `ci-smoke.sh`.
- كل الحاويات `restart: unless-stopped` وبلا root، ولكل خدمة healthcheck.
- **Pulse عبر Redis:** يفرض ملف compose القيمتين `PULSE_INGEST_DRIVER=redis` و`PULSE_REDIS_CONNECTION=queues` لكل حاويات Laravel، فلا يلزم تعديل `.env` على الخادم. كل طلب يضيف قياساته إلى stream في قاعدة Redis الخاصة بالطوابير (رقم 3، لا يمسّها `cache:clear`)، وحاوية `pulse` (`php artisan pulse:work`، حد ذاكرة `PULSE_MEM_LIMIT`) تجمعها وتكتبها في `pulse_aggregates` دفعات: upsert واحد لكل (فترة، مفتاح) في الدفعة بدل واحد لكل طلب، فلا ينتظر المستخدمون أقفال الصفوف الساخنة (مثل `spatie.permission.cache` و`settings:version`). إن توقفت `pulse` لم يتأثر أي طلب، لكن اللوحة تتأخر ويكبر الـ stream حتى يقلّمه Pulse (`PULSE_INGEST_KEEP`، 7 أيام). عند النشر الأول يكفي `up -d` (يبني الحاوية الجديدة)، ولا خطوة يدوية. التطوير المحلي على Laragon يبقى على `PULSE_INGEST_DRIVER=storage` (الافتراضي) ولا يحتاج `pulse:work`.

### 6.1 صيانة دورية
- **تحديث حزم Docker شهرياً (يدوي).** التحديثات التلقائية لا تشمل حزم Docker Engine لأنها من مستودع خارجي. مرة كل شهر في وقت هادئ: `sudo apt-get update && apt list --upgradable 2>/dev/null | grep -i docker`، ثم `sudo apt-get install --only-upgrade docker-ce docker-ce-cli containerd.io docker-compose-plugin docker-buildx-plugin`. مع `live-restore` تبقى الحاويات تعمل أثناء تحديث المحرك؛ بعده `docker compose ... ps` وتأكد أن الكل `healthy`.
- **سجل MySQL الثنائي (binlog).** مفعّل بصيغة ROW ويُحفظ 7 أيام (`binlog_expire_logs_seconds`)، وهو يحوي صفوفاً كاملة بما فيها بيانات شخصية، فهو جزء من البيانات الواجب حمايتها: لا يُنسخ ولا يُرسل ولا يُحمَّل خارج الخادم، ولا تُوسَّع مدة الاحتفاظ دون قرار، وأي تشفير للقرص يغطيه.
- **فحص `queue:failed` أسبوعياً.** `docker compose ... exec scheduler php artisan queue:failed` (أو شاشة Horizon). الوظائف الفاشلة (خاصة النسخ الاحتياطي) تبقى 30 يوماً ثم تُقلَّم. لا توجد تنبيهات تلقائية على الفشل حتى يختار المالك قناة (بريد أو رسائل)، فالفحص اليدوي هو الضمان الوحيد حالياً.
- **بعد تغيير `harden.sh`:** شغّله مرة أخرى (آمن عند التكرار)، وجرّب دخول SSH جديداً قبل إغلاق الجلسة الحالية.

## 7. النسخ الاحتياطي والاستعادة

### 7.1 كيف يعمل
- مهمة `BackupDatabaseJob` (طابور `critical`) تُجدول يومياً الساعة 02:30 بتوقيت العمل (يغيّرها `BACKUP_SCHEDULE_AT`) عبر `backup:run`، وتنفّذ في سلسلة واحدة: `mysqldump --single-transaction` ثم `gzip` ثم `age` ثم `rclone rcat`. لا يُكتب شيء غير مشفّر على القرص أبداً (لا ملف مؤقت ولا `tee`)، وفشل أي مرحلة يُفشل المهمة فتظهر Job فاشلة في Horizon بعد 3 محاولات.
- **لا تعمل المهمة الليلية ما دامت `BACKUP_RCLONE_REMOTE` فارغة** (النسخ التلقائي مؤجّل بقرار المالك، #52). تعبئتها تعيد تشغيلها من الليلة التالية. التشغيل اليدوي بلا وجهة يفشل كما كان.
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
- فحص المنافذ من خارج الخادم (المفتوح 80 و443، وSSH بحسب `ADMIN_IPS`).
- HTTPS بشهادة صالحة وتحويل HTTP إلى HTTPS.
- تجربة الرجوع لوسم سابق مرة واحدة، والتأكد أن المؤقّت لا يلغيه.
- أن النشر التلقائي يعمل بعد دمج حقيقي (سطر `result=exit-0` في `journalctl -u aijtimaeia-autodeploy`).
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
وتنفّذ المهمة نفسها `scripts/test-autodeploy.sh`: يشغَّل `autodeploy.sh` و`deploy-commit.sh` مع `git` و`docker` و`curl` وهمية، ويُتحقق من أن sha غير متغيّر أو صورة غير موجودة لا يفعلان شيئاً، وأن sha جديداً له صورة يُنشر دون أي اعتماد، وأن الـ sha يُسجَّل بعد نشر فاشل (فلا يُعاد)، وأن الرجوع اليدوي لا يُلغى، ورفض sha مشوّه، والخروج بصمت عند قفل مشغول، ورفض الـ commit الذي ليس على `main`، ورفض الأرشيف الذي فيه روابط رمزية أو صلبة، ومن فحص مدخلات `AUTODEPLOY_*` و`ADMIN_IPS` في `harden.sh`، ومن أن إعادة تشغيله تغلق حساب `ci-deploy` القديم وكل ما تركه.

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
