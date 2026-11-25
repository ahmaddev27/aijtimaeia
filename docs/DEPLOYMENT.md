# دليل النشر والتشغيل

يشرح هذا الدليل تشغيل النظام على خادم VPS واحد بـ Docker Compose. الخدمات: `caddy` و`app` و`horizon` و`scheduler` و`mysql` و`redis` (الملف `docker/compose.prod.yml`).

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
| `APP_KEY` | `php artisan key:generate --show` من أي نسخة محلية؛ يُحفظ نسخة منه خارج الخادم |
| `APP_URL` | `https://<النطاق>` |
| `APP_DOMAIN` | النطاق الذي يوجّه سجل DNS إلى الخادم |
| `DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD` | يُنشأ مستخدم MySQL بهذه البيانات وصلاحياته على قاعدته فقط |
| `REDIS_PASSWORD` | كلمة مرور قوية عشوائية |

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

أنشئ أيضاً بيئة (Environment) باسم `production` في GitHub، ويمكن إضافة موافقة يدوية عليها.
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

ملاحظات: الـ migrations لا تُعاد للخلف تلقائياً؛ إذا غيّرت النسخة الجديدة المخطط فاستعد النسخة الاحتياطية أو اكتب migration عكسي قبل الرجوع. حجم `public` مرتبط بالوسم فيرجع معه ملف assets الصحيح.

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
- مهمة `queue:prune-failed` المجدولة مؤجلة مع النسخ الاحتياطي (#52) لأن `routes/console.php` كود تطبيق خارج نطاق هذه المهمة؛ حتى ذلك الحين تُنظَّف يدوياً: `php artisan queue:prune-failed --hours=168`.
- كل الحاويات `restart: unless-stopped` وبلا root، ولكل خدمة healthcheck.

## 7. النسخ الاحتياطي والاستعادة
يُستكمل في المهمة #52 (نسخ احتياطي مشفّر خارج الخادم، واختبار الاستعادة). لا تنفّذ migration على بيانات حقيقية قبل وجود نسخة.

## 8. ما يحتاج الخادم الحقيقي للتحقق
- فحص المنافذ من خارج الخادم (المفتوح 80 و443 فقط، وSSH لعناوين الإدارة فقط).
- HTTPS بشهادة صالحة وتحويل HTTP إلى HTTPS.
- تجربة الرجوع لوسم سابق مرة واحدة.
- تشفير القرص عند المزوّد.
