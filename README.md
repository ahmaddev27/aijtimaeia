# نظام إدارة صرف المساعدات الاجتماعية

نظام ويب عربي لإدارة دراسات الحالة وصرف المساعدات الاجتماعية. فيه ثلاث واجهات رئيسية:
- **الاستعلام:** البحث في سجل الأشخاص وفلترته.
- **دراسة الحالة:** إنشاء الدراسة وطباعة كتابها.
- **الاعتماد والصرف:** البحث برقم الصادر وتسجيل الصرف أو الرفض.

## الوثائق
- [وثيقة المتطلبات SRS](docs/SRS.md)
- [نموذج البيانات وقواعد الدمج](docs/DATA_MODEL.md)
- [خطة التطوير](docs/DEVELOPMENT_PLAN.md)
- [قواعد العمل الملزمة](CLAUDE.md)

## حماية البيانات
- البيانات الحقيقية لا تدخل هذا المستودع أبداً.
- ملفات الإكسيل المصدرية تبقى خارج المجلد.
- فحص `scripts/check-sensitive-data.php` يرفض أي ملف بيانات أو رقم هوية أو جوال، ويعمل في ثلاثة أماكن:
  - قبل كل commit.
  - على رسالة الـ commit.
  - في الـ CI.

بعد أول استنساخ للمستودع، فعّل الفحص المحلي:

```bash
git config core.hooksPath .githooks
```

## بيئة التطوير
- Laragon على ويندوز: PHP 8.4، MySQL 8.4، Redis، Node.
- خطوات التشغيل التفصيلية تُضاف في المرحلة M1.

## تشغيل محلي على Laragon
المتطلبات: PHP 8.4، Composer 2، Node 24 مع npm 11، MySQL 8.4، وRedis (اختياري في M1).

1. أنشئ قاعدتين بترميز `utf8mb4` وتسوية `utf8mb4_0900_ai_ci`: `aijtimaeia` للتطوير و`aijtimaeia_testing` للاختبارات.
2. انسخ ملف البيئة واضبط بيانات الاتصال بقاعدة البيانات (لا يُرفع `.env` إلى git أبداً):
   ```bash
   cp .env.example .env
   ```
3. ثبّت الاعتماديات وولّد المفتاح وشغّل الهجرات:
   ```bash
   composer install
   php artisan key:generate
   php artisan migrate
   npm ci
   ```
   يضبط `composer install` تلقائياً `core.hooksPath` على `.githooks` إذا وُجد مجلد `.git`.
4. شغّل الواجهة والخادم:
   ```bash
   npm run dev
   php artisan serve
   ```
   وللبناء الإنتاجي: `npm run build`.
5. الاختبارات (تستخدم MySQL `aijtimaeia_testing`): `composer test`.

الوقت: التخزين بتوقيت UTC (`APP_TIMEZONE`)، و«اليوم» و«الشهر» و«السنة» تُحسب بتوقيت `Asia/Gaza` (`APP_BUSINESS_TIMEZONE`) عبر `App\Support\BusinessTime`.
