<?php

return [
    'grand_total' => 'المجموع الكلي',
    'title' => 'موازنات المحافظات',
    'status' => [
        'saved' => 'سُجّلت الحركة.',
        'month_saved' => 'حُفظت موازنة الشهر.',
        'fund_added' => 'أُضيف الصندوق.',
        'fund_updated' => 'حُدّث الصندوق.',
    ],
    'errors' => [
        'throttled' => 'محاولات كثيرة. حاول بعد قليل.',
        'amount_zero' => 'يجب أن يكون المبلغ مختلفاً عن صفر.',
        'note_required' => 'سبب التصحيح مطلوب.',
        'change_note_required' => 'سبب التعديل مطلوب لأن الشهر له مبلغ مدخل من قبل.',
        'month_busy' => 'مستخدم آخر يحفظ هذا الشهر الآن. أعد المحاولة بعد قليل.',
        'name_taken' => 'اسم الصندوق مستخدم من قبل.',
        'unknown_line' => 'بند غير معروف في الجدول.',
    ],
    'card_warning' => 'تنبيه: مبلغ الصرف (:amount) أكبر من المتبقي من موازنة البند (:remaining). يمكنك الصرف رغم ذلك.',
    'line_errors' => [
        'governorate_inactive' => 'المحافظة المختارة غير موجودة أو غير فعّالة.',
        'both' => 'اختر صندوقاً أو محافظة للبند، لا الاثنين معاً.',
    ],
    'attributes' => [
        'year' => 'السنة',
        'month' => 'الشهر',
        'currency' => 'العملة',
        'amount' => 'المبلغ',
        'amounts' => 'المبالغ',
        'entry_date' => 'تاريخ الحركة',
        'note' => 'الملاحظة',
        'page' => 'الصفحة',
        'name' => 'اسم الصندوق',
        'is_active' => 'الحالة',
        'budget_fund_id' => 'البند',
    ],
    'report' => [
        'title' => 'تقرير الموازنة الشهري',
        'pdf_title' => 'جميع البنود المالية بعملة :currency لموازنة شهر :month لعام :year',
        'date_line' => "التاريخ : :date \u{00A0}:time",
        // The sheet's order: the first column is the rightmost one on the page.
        'columns' => [
            'number' => 'الرقم',
            'name' => 'المحافظة',
            'spent' => 'المبلغ المصروف',
            'monthly' => 'المبلغ الشهري',
            'carried' => 'مبلغ مرحّل',
            'available' => 'المبلغ المتوفر',
            'extra' => 'رصيد إضافي',
            'remaining' => 'المبلغ المتبقي',
        ],
    ],
];
