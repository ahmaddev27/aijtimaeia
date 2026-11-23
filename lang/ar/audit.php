<?php

return [
    'title' => 'سجل التدقيق',
    'description' => 'عرض فقط: لا يمكن تعديل أي قيد أو حذفه.',
    'export_title' => 'سجل التدقيق',
    'attributes' => [
        'from' => 'من تاريخ',
        'to' => 'إلى تاريخ',
        'log_name' => 'نوع السجل',
        'event' => 'نوع العملية',
        'causer_id' => 'المستخدم',
        'subject_type' => 'نوع الكائن',
    ],
    'filters' => [
        'from' => 'من',
        'to' => 'إلى',
        'log_name' => 'السجل',
        'event' => 'العملية',
        'causer_id' => 'المستخدم رقم',
        'subject_type' => 'الكائن',
    ],
    'columns' => [
        'time' => 'الوقت',
        'user' => 'المستخدم',
        'log' => 'السجل',
        'event' => 'العملية',
        'subject' => 'الكائن',
        'details' => 'التفاصيل',
    ],
    'details' => [
        'ip' => 'العنوان',
        'table' => 'الجدول',
        'filter_keys' => 'الفلاتر المستخدمة',
        'text_lengths' => 'أطوال النصوص',
        'rows' => 'عدد الصفوف',
        'granted' => 'صلاحيات أُضيفت',
        'revoked' => 'صلاحيات سُحبت',
    ],
    'yes' => 'نعم',
    'no' => 'لا',
    'system' => 'النظام',
    'change' => ':field: :old ← :new',
];
