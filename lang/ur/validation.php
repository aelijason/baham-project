<?php

return [
    'required' => ':attribute درج کرنا ضروری ہے۔',
    'accepted' => ':attribute کی تصدیق ضروری ہے۔',
    'email' => ':attribute درست ای میل ہونا چاہیے۔',
    'string' => ':attribute متن ہونا چاہیے۔',
    'current_password' => 'موجودہ پاس ورڈ درست نہیں ہے۔',
    'integer' => ':attribute پورا عدد ہونا چاہیے۔',
    'required_with' => ':values کے ساتھ :attribute درج کرنا ضروری ہے۔',
    'gte' => ['numeric' => ':attribute کم از کم :value ہونا چاہیے۔'],
    'min' => ['numeric' => ':attribute کم از کم :min ہونا چاہیے۔'],
    'date_format' => ':attribute کی شکل :format ہونی چاہیے۔',
    'before_or_equal' => ':attribute کی تاریخ :date یا اس سے پہلے ہونی چاہیے۔',
    'unique' => 'یہ :attribute پہلے سے استعمال میں ہے۔',
    'confirmed' => ':attribute کی تصدیق یکساں نہیں ہے۔',
    'in' => ':attribute کا انتخاب درست نہیں۔',
    'regex' => ':attribute کی شکل درست نہیں۔',
    'max' => [
        'string' => ':attribute زیادہ سے زیادہ :max حروف کا ہو سکتا ہے۔',
        'numeric' => ':attribute زیادہ سے زیادہ :max ہو سکتا ہے۔',
    ],
    'password' => [
        'min' => 'پاس ورڈ کم از کم :min حروف کا ہونا چاہیے۔',
    ],
    'attributes' => [
        'name' => 'نمایاں نام',
        'email' => 'ای میل پتہ',
        'birth_date' => 'تاریخ پیدائش',
        'password' => 'پاس ورڈ',
        'password_confirmation' => 'پاس ورڈ دوبارہ لکھیں',
        'adult_declaration' => '18 سال کی عمر',
        'preview_consent' => 'آزمائشی استعمال',
        'locale' => 'زبان',
        'return_route' => 'واپسی کا صفحہ',
        'token' => 'بحالی کا لنک',
    ],
];
