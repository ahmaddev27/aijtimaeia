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
        'governorate' => 'أفراد الهيكل بلا محافظة',
        'sector' => 'أفراد الهيكل بلا قاطع',
        'region' => 'أفراد الهيكل بلا منطقة',
        'org_task' => 'أفراد الهيكل بلا مهمة',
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
            'title' => 'تقرير أفراد الهيكل حسب المحافظة والقاطع والمنطقة',
            'columns' => ['governorate' => 'المحافظة', 'sector' => 'القاطع', 'region' => 'المنطقة', 'people' => 'عدد أفراد الهيكل'],
        ],
        'persons_tasks' => [
            'title' => 'تقرير أفراد الهيكل حسب المهمة',
            'columns' => ['task' => 'المهمة', 'people' => 'عدد أفراد الهيكل'],
        ],
        'persons_lists' => [
            'title' => 'تقرير القوائم',
            'columns' => ['list' => 'القائمة', 'committee' => 'اللجنة', 'people' => 'عدد أفراد الهيكل'],
        ],
        'persons_quality' => [
            'title' => 'تقرير جودة البيانات',
            'columns' => ['section' => 'القسم', 'item' => 'البند', 'status' => 'الحالة', 'count' => 'العدد'],
        ],
    ],
];
