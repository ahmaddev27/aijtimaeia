<?php

return [
    'errors' => [
        'period_not_plannable' => 'اختر الشهر الحالي أو شهراً قادماً خلال سنة.',
        'quota_below_generated' => 'لا يمكن أن تقل الحصة عن عدد التذاكر المولّدة لهذا الشهر (:generated).',
        'over_quota' => 'العدد المطلوب أكبر من المتبقي من الحصة (:remaining).',
        'not_revealable' => 'لا يُعرض رقم التذكرة إلا وهي فعّالة وغير منتهية.',
        'not_revocable' => 'لا تُلغى إلا التذكرة الفعّالة.',
        'key_missing' => 'مفتاح تذاكر الطلبات غير مضبوط على الخادم، راجع مسؤول النظام.',
        'throttled' => 'طلبات كثيرة في وقت قصير. حاول بعد قليل.',
    ],
    'status' => [
        'quota_saved' => 'حُفظت الحصة.',
        'revoked' => 'أُلغيت التذكرة.',
        'revoked_all' => 'أُلغيت :count تذكرة فعّالة.',
        'note_saved' => 'حُفظت الملاحظة.',
        'intake_opened' => 'فُتح استقبال الطلبات.',
        'intake_closed' => 'أُوقف استقبال الطلبات.',
    ],
    'attributes' => [
        'governorate_id' => 'المحافظة',
        'period' => 'الشهر',
        'quota' => 'الحصة',
        'count' => 'العدد',
        'note' => 'الملاحظة',
        'status' => 'الحالة',
        'code' => 'رقم التذكرة',
        'open' => 'حالة الاستقبال',
    ],
    'export' => [
        'table' => 'تذاكر الطلبات',
        'columns' => [
            'ticket_code' => 'رقم التذكرة',
            'governorate' => 'المحافظة',
            'period' => 'الشهر',
            'expires_at' => 'تاريخ الانتهاء',
            'note' => 'ملاحظة',
        ],
        'filters' => [
            'governorate_id' => 'المحافظة',
            'period' => 'الشهر',
        ],
    ],
];
