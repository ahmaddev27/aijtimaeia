<?php

return [
    'hints' => [
        'phone_full' => 'إن كان المقصود رقم جوال فأدخله كاملاً (05xxxxxxxx).',
    ],
    'errors' => [
        'invalid_number' => 'أدخل 9 أرقام للهوية أو رقم جوال.',
        'name_too_short' => 'أدخل حرفين على الأقل للبحث بالاسم.',
        'secondary_filter_alone' => 'لا يمكن الفلترة بالتحقق أو الجنس أو المصدر وحدها، أضف فلتراً آخر أو نص بحث.',
        'throttled' => 'تجاوزت الحد المسموح من طلبات البحث. حاول بعد قليل.',
    ],
    'attributes' => [
        'q' => 'نص البحث',
        'governorate_id' => 'المحافظة',
        'sector_id' => 'القاطع',
        'region_id' => 'المنطقة',
        'org_task_id' => 'المهمة',
        'committee_id' => 'اللجنة',
        'is_leadership' => 'هيئة القيادة',
        'in_allowance_list' => 'كشف النثرية',
        'id_status' => 'حالة الهوية',
        'is_verified' => 'التحقق',
        'gender' => 'الجنس',
        'source' => 'المصدر',
        'sort' => 'الترتيب',
        'dir' => 'اتجاه الترتيب',
        'page' => 'الصفحة',
        'per_page' => 'حجم الصفحة',
    ],
    'page' => [
        'title' => 'الاستعلام',
        'placeholder' => 'ابحث بالاسم أو الهوية أو الجوال',
        'search' => 'بحث',
        'empty' => 'لا توجد نتائج.',
        'total' => 'عدد النتائج',
    ],
];
