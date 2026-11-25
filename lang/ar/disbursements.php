<?php

return [
    'attributes' => ['number' => 'رقم الصادر'],
    'not_found' => 'لا توجد دراسة بهذا الرقم',
    'done' => [
        'approved' => 'تم تأكيد الصرف.',
        'rejected' => 'تم رفض الدراسة.',
        'reverted' => 'تم التراجع، والدراسة الآن قيد الانتظار.',
    ],
    'errors' => [
        'invalid_transition' => 'لا يمكن تنفيذ هذا الإجراء. الدراسة الآن: :status.',
        'throttled' => 'طلبات كثيرة، حاول بعد قليل.',
    ],
    'validation' => [
        'confirm' => 'يجب تأكيد الصرف صراحةً.',
        'reject_reason_required' => 'سبب الرفض مطلوب.',
        'revert_reason_required' => 'سبب التراجع مطلوب.',
        'reason_max' => 'السبب لا يزيد على :max حرف.',
    ],
];
