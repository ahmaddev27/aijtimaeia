<?php

namespace App\Console\Commands;

use App\Services\SuperAdminService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;

class CreateSuperAdminCommand extends Command
{
    protected $signature = 'users:create-super-admin';

    protected $description = 'إنشاء حساب سوبر أدمن من سطر الأوامر';

    public function handle(SuperAdminService $superAdmins): int
    {
        $name = trim((string) $this->ask('الاسم الكامل'));
        $username = Str::lower(trim((string) $this->ask('اسم المستخدم')));
        $password = (string) $this->secret('كلمة المرور');
        $confirmation = (string) $this->secret('تأكيد كلمة المرور');

        $errors = $this->validationErrors($superAdmins, $name, $username, $password, $confirmation);

        if ($errors !== []) {
            collect($errors)->each(fn (string $error) => $this->error($error));

            return self::FAILURE;
        }

        $superAdmins->create($name, $username, $password);
        $this->info("تم إنشاء السوبر أدمن «{$username}». سيُطلب منه تفعيل التحقق الثنائي عند أول دخول.");

        return self::SUCCESS;
    }

    /**
     * Strength rules apply in every environment, unlike the app-wide defaults that relax locally.
     *
     * @return list<string>
     */
    private function validationErrors(
        SuperAdminService $superAdmins,
        string $name,
        string $username,
        string $password,
        string $confirmation,
    ): array {
        $validator = Validator::make(
            ['name' => $name, 'username' => $username, 'password' => $password, 'password_confirmation' => $confirmation],
            [
                'name' => ['required', 'string', 'max:255'],
                'username' => ['required', 'string', 'min:3', 'max:50', 'regex:/^[a-z0-9._-]+$/'],
                'password' => ['required', 'confirmed', Password::min(12)->mixedCase()->letters()->numbers()->symbols()],
            ],
            [
                'name.required' => 'الاسم مطلوب.',
                'username.required' => 'اسم المستخدم مطلوب.',
                'username.min' => 'اسم المستخدم قصير جداً (3 أحرف على الأقل).',
                'username.regex' => 'اسم المستخدم يقبل حروفاً لاتينية صغيرة وأرقاماً و . _ - فقط.',
                'password.required' => 'كلمة المرور مطلوبة.',
                'password.confirmed' => 'تأكيد كلمة المرور غير مطابق.',
                'password.min' => 'كلمة المرور قصيرة (12 حرفاً على الأقل).',
                'password.mixed' => 'كلمة المرور يجب أن تحوي أحرفاً كبيرة وصغيرة.',
                'password.letters' => 'كلمة المرور يجب أن تحوي أحرفاً.',
                'password.numbers' => 'كلمة المرور يجب أن تحوي أرقاماً.',
                'password.symbols' => 'كلمة المرور يجب أن تحوي رموزاً.',
            ],
        );

        $errors = $validator->errors()->all();

        if ($errors === [] && $superAdmins->usernameTaken($username)) {
            $errors[] = 'اسم المستخدم مستخدم من قبل.';
        }

        return $errors;
    }
}
