<?php

return [
    'title' => 'بيانات الشهداء',
    'flash' => [
        'created' => 'أُضيف السجل.',
        'updated' => 'حُفظت التعديلات.',
        'approved' => 'اعتُمد التحديث.',
        'rejected' => 'رُفض التحديث.',
    ],
    'attributes' => ['note' => 'سبب الرفض'],
    'filters' => [
        'q' => 'بحث',
        'governorate_id' => 'المحافظة',
        'link_status' => 'حالة التحديث',
    ],
    'sections' => [
        'personal' => 'بيانات الشهيد',
        'employment' => 'العمل',
        'organisation' => 'البيانات التنظيمية',
        'agent' => 'الوكيل',
        'residence' => 'السكن والأسرة',
    ],
    // Columns of the export that are not fields of the form.
    'columns' => [
        'number' => 'الرقم',
        'link_status' => 'حالة التحديث',
    ],
    'yes' => 'نعم',
    'no' => 'لا',
];
