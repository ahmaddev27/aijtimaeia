<?php

return [
    'errors' => [
        // One text for every wrong ticket, identity or earlier request: it must not tell which part failed.
        'verification_failed' => 'تعذّر التحقق من البيانات',
        'intake_closed' => 'استقبال الطلبات متوقف حالياً، يرجى المحاولة لاحقاً',
        'throttled' => 'طلبات كثيرة في وقت قصير. حاول بعد قليل.',
        'session_expired' => 'انتهت صلاحية الصفحة. أعد المحاولة.',
    ],
    'attributes' => [
        'national_id' => 'رقم الهوية',
        'code' => 'رقم التذكرة',
    ],
];
