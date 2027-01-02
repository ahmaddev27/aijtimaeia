<?php

return [
    'attributes' => [
        'person_id' => 'الشخص',
        'national_id' => 'رقم الهوية',
        'person' => 'بيانات الشخص',
        'person.full_name' => 'الاسم',
        'person.national_id' => 'رقم الهوية',
        'person.gender' => 'الجنس',
        'person.birth_date' => 'تاريخ الميلاد',
        'person.marital_status' => 'الحالة الاجتماعية',
        'person.address' => 'العنوان',
        'person.phone_primary' => 'رقم الجوال',
        'person.governorate_id' => 'المحافظة',
        'person.sector_id' => 'القاطع',
        'person.region_id' => 'المنطقة',
        'person.org_task_id' => 'المهمة التنظيمية',
        'task_title' => 'المهمة',
        'family_size' => 'عدد أفراد الأسرة',
        'housing_type' => 'نوع السكن',
        'housing_condition' => 'حالة السكن',
        'rent_amount' => 'قيمة الإيجار',
        'rent_currency' => 'عملة الإيجار',
        'case_description' => 'وصف الحالة',
        'sender_type' => 'الجهة المرسلة',
        'sender_committee_id' => 'اللجنة',
        'sender_name' => 'اسم الجهة',
        'amount' => 'المبلغ',
        'currency' => 'العملة',
    ],

    'lookup' => [
        'found' => 'تم العثور على الشخص.',
        'not_found' => 'لا يوجد شخص بهذه الهوية. يمكنك إدخال بياناته يدوياً وسيُضاف شخصاً جديداً مع الدراسة.',
        'deleted' => 'هذه الهوية تخص شخصاً محذوفاً من السجل، ولا يمكن إنشاء دراسة له من هنا.',
        'id_not_valid' => 'رقم الهوية غير سليم (:status). يمكنك المتابعة، وسيُسجَّل كما أُدخل.',
        'throttled' => 'عدد كبير من عمليات البحث، حاول بعد قليل.',
    ],

    'close_names' => [
        'same' => 'الاسم نفسه',
        'close' => 'اسم قريب',
    ],

    'errors' => [
        'person_missing' => 'الشخص المحدد غير موجود.',
        'person_deleted' => 'الشخص المحدد محذوف من السجل.',
        'field_locked' => 'هذا الحقل له قيمة محفوظة ولا يمكن تغييره بهذا الزر.',
        'update_forbidden' => 'لا تملك صلاحية تعديل بيانات الشخص.',
        'create_person_forbidden' => 'لا تملك صلاحية إضافة شخص جديد.',
        'person_required' => 'اختر الشخص أولاً.',
        'sender_committee_missing' => 'اللجنة المختارة غير موجودة أو غير مفعّلة.',
        'sender_committee_required' => 'اختر اللجنة المرسلة.',
        'sender_name_invalid' => 'اسم الجهة يجب أن يكون نصاً في سطر واحد بلا الرمزين < >.',
        'sender_name_required' => 'اكتب اسم الجهة المرسلة.',
        'study_date_invalid' => 'تاريخ الدراسة غير صالح.',
        'same_month' => 'لهذا الاسم دراسة حالة في شهر :month، ولا يُدخل الاسم إلا مرة واحدة في الشهر.',
        'study_date_future' => 'تاريخ الدراسة لا يكون بعد اليوم.',
    ],

    'repeat' => [
        'saved' => 'تم صرف دراسة جديدة برقم الصادر :number.',
        'errors' => [
            'not_disbursed' => 'يمكن تكرار الصرف لدراسة تم صرفها فقط.',
            'person_deleted' => 'صاحب هذه الدراسة محذوف من السجل، ولا يمكن الصرف له من جديد.',
            'stale' => 'تغيّرت دراسات «تم الصرف» لهذا الشخص بعد فتح هذه الصفحة (إضافة صرف أو حذف دراسة مصروفة). أعد تحميل الصفحة وراجِع الصرف ثم حاول من جديد.',
            'incomplete' => 'بيانات هذه الدراسة ناقصة (مثل الجهة المرسلة)، أكمل البيانات من النموذج ثم احفظ.',
        ],
    ],

    'saved' => 'تم إنشاء دراسة الحالة برقم الصادر :number.',
    'status_pending' => 'قيد الانتظار',

    'show' => [
        'title' => 'دراسة الحالة :number',
        'not_available' => 'غير متوفر',
    ],
];
