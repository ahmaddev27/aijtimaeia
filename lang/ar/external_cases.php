<?php

return [
    'attributes' => [
        'q' => 'البحث',
        'status' => 'المرحلة',
        'governorate_id' => 'المحافظة',
        'date_from' => 'من تاريخ',
        'date_to' => 'إلى تاريخ',
        'outgoing_number' => 'رقم الصادر',
        'national_id' => 'رقم الهوية',
        'person' => 'بيانات الشخص',
        'person.full_name' => 'الاسم',
        'person.gender' => 'الجنس',
        'person.birth_date' => 'تاريخ الميلاد',
        'person.marital_status' => 'الحالة الاجتماعية',
        'person.phone' => 'رقم الجوال',
        'person.governorate_id' => 'المحافظة',
        'person.address' => 'العنوان',
        'family_size' => 'عدد أفراد الأسرة',
        'housing_type' => 'نوع السكن',
        'housing_condition' => 'حالة السكن',
        'rent_amount' => 'قيمة الإيجار',
        'rent_currency' => 'عملة الإيجار',
        'case_description' => 'وصف الحالة',
        'amount' => 'المبلغ',
        'currency' => 'العملة',
    ],

    'lookup' => [
        'structure' => 'هذا الشخص من أعضاء الهيكل، استخدم قسم دراسة الحالة.',
        'other_governorate' => 'هذه الهوية مسجلة في محافظة أخرى، ولا يمكنك إضافة حالة لها.',
        'new' => 'لا توجد حالات سابقة بهذه الهوية. أدخل بيانات الشخص.',
        'id_not_valid' => 'رقم الهوية غير سليم (:status). يمكنك المتابعة، وسيُسجَّل كما أُدخل.',
        'throttled' => 'عدد كبير من عمليات البحث، حاول بعد قليل.',
    ],

    'errors' => [
        'id_unusable' => 'رقم الهوية غير صالح: يجب أن يتكون من 9 أرقام.',
        'structure' => 'هذا الشخص من أعضاء الهيكل، استخدم قسم دراسة الحالة.',
        'governorate_forbidden' => 'لا تملك صلاحية الإضافة في هذه المحافظة.',
        'person_other_governorate' => 'هذه الهوية مسجلة في محافظة أخرى.',
        'phone_invalid' => 'رقم الجوال غير صالح.',
        'not_pending_update' => 'لا يمكن تعديل الطلب بعد أن تجاوز مرحلة بانتظار المحافظة.',
        'not_pending_delete' => 'لا يمكن حذف الطلب بعد أن تجاوز مرحلة بانتظار المحافظة.',
        'letter_incomplete' => 'بيانات الشخص المحفوظة في الطلب ناقصة، ولا يمكن إصدار الكتاب.',
    ],

    'saved' => 'تم إنشاء الطلب برقم الصادر :number.',
    'updated' => 'تم تعديل الطلب.',
    'deleted' => 'تم حذف الطلب.',
    'title' => 'حالات خارج الهيكل',
];
