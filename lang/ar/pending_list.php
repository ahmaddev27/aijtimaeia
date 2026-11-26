<?php

return [
    'title' => 'قيد الانتظار',
    'description' => 'الدراسات التي تنتظر القرار، الأقدم أولاً.',

    'attributes' => [
        'governorate_id' => 'المحافظة',
        'created_by' => 'المُنشئ',
        'from' => 'من تاريخ',
        'to' => 'إلى تاريخ',
        'page' => 'الصفحة',
        'per_page' => 'عدد الصفوف',
    ],

    'export' => [
        'table' => 'الدراسات قيد الانتظار',
        'columns' => ['رقم/سنة', 'الاسم', 'المحافظة', 'المُنشئ', 'تاريخ الإنشاء'],
        'filter_governorate' => 'المحافظة:',
        'filter_creator' => 'المُنشئ:',
        'filter_from' => 'من تاريخ:',
        'filter_to' => 'إلى تاريخ:',
        'filter_oldest_first' => 'الترتيب: الأقدم أولاً',
    ],
];
