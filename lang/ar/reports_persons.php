<?php

return [
    'unspecified' => 'غير محدد',
    'total' => 'المجموع',
    'attributes' => [
        'governorate_id' => 'المحافظة',
        'sector_id' => 'القاطع',
        'committee_id' => 'اللجنة',
        'list' => 'القائمة',
        'type' => 'نوع البند',
        'status' => 'حالة البند',
    ],
    'lists' => [
        'leadership' => 'هيئة القيادة',
        'allowance' => 'كشف النثرية وأمناء السر',
    ],
    'unlinked' => [
        'governorate' => 'أشخاص بلا محافظة',
        'sector' => 'أشخاص بلا قاطع',
        'region' => 'أشخاص بلا منطقة',
        'org_task' => 'أشخاص بلا مهمة',
    ],
    'committees' => 'اللجان',
    'reviews_note' => 'بنود المراجعة التي لا شخص لها لا تتبع أي محافظة: تُحسب في الأرقام العامة فقط، ولا تظهر عند اختيار محافظة.',
    'sections' => [
        'id_status' => 'حالة الهوية',
        'reviews' => 'بنود المراجعة',
        'unlinked' => 'قيم غير مربوطة',
    ],
    'export' => [
        'persons_structure' => [
            'title' => 'تقرير الأشخاص حسب الهيكل',
            'columns' => ['governorate' => 'المحافظة', 'sector' => 'القاطع', 'region' => 'المنطقة', 'people' => 'عدد الأشخاص'],
        ],
        'persons_tasks' => [
            'title' => 'تقرير الأشخاص حسب المهمة',
            'columns' => ['task' => 'المهمة', 'people' => 'عدد الأشخاص'],
        ],
        'persons_lists' => [
            'title' => 'تقرير القوائم',
            'columns' => ['list' => 'القائمة', 'committee' => 'اللجنة', 'people' => 'عدد الأشخاص'],
        ],
        'persons_quality' => [
            'title' => 'تقرير جودة البيانات',
            'columns' => ['section' => 'القسم', 'item' => 'البند', 'status' => 'الحالة', 'count' => 'العدد'],
        ],
    ],
];
