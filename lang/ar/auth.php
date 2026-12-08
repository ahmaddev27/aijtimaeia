<?php

return [
    'failed' => 'بيانات الدخول غير صحيحة.',
    'password' => 'كلمة المرور المدخلة غير صحيحة.',
    'throttle' => 'محاولات دخول كثيرة. يرجى المحاولة مرة أخرى بعد :minutes دقيقة.',
    'temporary_password_expired' => 'انتهت مدة كلمة المرور المؤقتة. اطلب من المدير إعادة تعيين كلمة المرور.',
    'two_factor_locked' => 'محاولات تحقق كثيرة. أُقفل التحقق بخطوتين مؤقتاً، حاول بعد :minutes دقيقة.',
    'confirm_throttled' => 'محاولات تأكيد كثيرة. حاول بعد قليل.',
    'password_change_required' => 'يجب تغيير كلمة المرور أولاً لتتمكن من استخدام النظام.',
    'session_expired' => 'انتهت جلستك. يرجى تسجيل الدخول مرة أخرى.',
    // Fortify and the starter kit flash these slugs as the status; the middleware shows their Arabic text instead.
    'status' => [
        'password-updated' => 'تم تحديث كلمة المرور.',
        'profile-information-updated' => 'تم تحديث البيانات.',
        'two-factor-authentication-enabled' => 'تم تفعيل التحقق بخطوتين.',
        'two-factor-authentication-confirmed' => 'تم تأكيد التحقق بخطوتين.',
        'two-factor-authentication-disabled' => 'تم تعطيل التحقق بخطوتين.',
        'recovery-codes-generated' => 'تم إنشاء رموز استرداد جديدة.',
        'password-confirmed-wipe' => 'تم تأكيد كلمة المرور. اضغط زر التأكيد في نافذة التفريغ لإكمال العملية.',
        'password-confirmed-resume' => 'تم تأكيد كلمة المرور. أعد الإجراء الذي طلبته الآن، ولن تُسأل عنها مرة أخرى في هذه الجلسة.',
    ],
];
