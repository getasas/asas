<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Validation Language Lines (Arabic)
    |--------------------------------------------------------------------------
    |
    | Same keys as lang/en/validation.php. When a rule is added there, add it
    | here too (tests/Feature/TranslationsCompleteTest.php compares the keys).
    |
    */

    'accepted'        => 'يجب الموافقة على :attribute.',
    'accepted_if'     => 'يجب الموافقة على :attribute عندما يكون :other هو :value.',
    'active_url'      => 'حقل :attribute ليس رابطًا صحيحًا.',
    'after'           => 'يجب أن يكون حقل :attribute تاريخًا بعد :date.',
    'after_or_equal'  => 'يجب أن يكون حقل :attribute تاريخًا بعد :date أو مطابقًا له.',
    'alpha'           => 'يجب أن يحتوي حقل :attribute على أحرف فقط.',
    'alpha_dash'      => 'يجب أن يحتوي حقل :attribute على أحرف وأرقام وشرطات فقط.',
    'alpha_num'       => 'يجب أن يحتوي حقل :attribute على أحرف وأرقام فقط.',
    'any_of'          => 'قيمة :attribute غير صحيحة.',
    'array'           => 'يجب أن يكون حقل :attribute قائمة.',
    'array_keys'      => 'يجب أن يحتوي حقل :attribute على المفاتيح التالية فقط: :values.',
    'ascii'           => 'يجب أن يحتوي حقل :attribute على أحرف وأرقام ورموز إنجليزية فقط.',
    'base64'          => 'يجب أن يكون حقل :attribute نصًا بترميز Base64 صحيح.',
    'before'          => 'يجب أن يكون حقل :attribute تاريخًا قبل :date.',
    'before_or_equal' => 'يجب أن يكون حقل :attribute تاريخًا قبل :date أو مطابقًا له.',
    'between'         => [
        'array'   => 'يجب أن يحتوي حقل :attribute على عدد عناصر بين :min و:max.',
        'file'    => 'يجب أن يكون حجم :attribute بين :min و:max كيلوبايت.',
        'numeric' => 'يجب أن تكون قيمة :attribute بين :min و:max.',
        'string'  => 'يجب أن يكون عدد أحرف :attribute بين :min و:max.',
    ],
    'boolean'           => 'يجب أن تكون قيمة :attribute صح أو خطأ.',
    'can'               => 'يحتوي حقل :attribute على قيمة غير مصرح بها.',
    'confirmed'         => 'تأكيد :attribute غير مطابق.',
    'contains'          => 'ينقص حقل :attribute قيمة مطلوبة.',
    'current_password'  => 'كلمة المرور غير صحيحة.',
    'date'              => 'حقل :attribute ليس تاريخًا صحيحًا.',
    'date_equals'       => 'يجب أن يكون حقل :attribute تاريخًا مطابقًا لـ :date.',
    'date_format'       => 'صيغة :attribute لا تطابق الصيغة :format.',
    'decimal'           => 'يجب أن يحتوي حقل :attribute على :decimal منازل عشرية.',
    'declined'          => 'يجب رفض :attribute.',
    'declined_if'       => 'يجب رفض :attribute عندما يكون :other هو :value.',
    'different'         => 'يجب أن يختلف حقل :attribute عن :other.',
    'digits'            => 'يجب أن يتكون حقل :attribute من :digits أرقام.',
    'digits_between'    => 'يجب أن يكون عدد أرقام :attribute بين :min و:max.',
    'dimensions'        => 'أبعاد صورة :attribute غير صحيحة.',
    'distinct'          => 'قيمة :attribute مكررة.',
    'doesnt_contain'    => 'يجب ألا يحتوي حقل :attribute على أي من القيم التالية: :values.',
    'doesnt_end_with'   => 'يجب ألا ينتهي حقل :attribute بأي من القيم التالية: :values.',
    'doesnt_start_with' => 'يجب ألا يبدأ حقل :attribute بأي من القيم التالية: :values.',
    'email'             => 'يجب أن يكون حقل :attribute بريدًا إلكترونيًا صحيحًا.',
    'encoding'          => 'يجب أن يكون ترميز :attribute هو :encoding.',
    'ends_with'         => 'يجب أن ينتهي حقل :attribute بإحدى القيم التالية: :values.',
    'enum'              => 'قيمة :attribute المختارة غير صحيحة.',
    'exists'            => 'قيمة :attribute المختارة غير صحيحة.',
    'extensions'        => 'يجب أن يكون امتداد :attribute أحد الامتدادات التالية: :values.',
    'file'              => 'يجب أن يكون حقل :attribute ملفًا.',
    'filled'            => 'يجب إدخال قيمة في :attribute.',
    'gt'                => [
        'array'   => 'يجب أن يحتوي حقل :attribute على أكثر من :value عناصر.',
        'file'    => 'يجب أن يكون حجم :attribute أكبر من :value كيلوبايت.',
        'numeric' => 'يجب أن تكون قيمة :attribute أكبر من :value.',
        'string'  => 'يجب أن يكون عدد أحرف :attribute أكثر من :value.',
    ],
    'gte' => [
        'array'   => 'يجب أن يحتوي حقل :attribute على :value عناصر أو أكثر.',
        'file'    => 'يجب ألا يقل حجم :attribute عن :value كيلوبايت.',
        'numeric' => 'يجب ألا تقل قيمة :attribute عن :value.',
        'string'  => 'يجب ألا يقل عدد أحرف :attribute عن :value.',
    ],
    'hex_color'     => 'يجب أن يكون حقل :attribute لونًا صحيحًا بالصيغة السداسية العشرية.',
    'image'         => 'يجب أن يكون حقل :attribute صورة.',
    'in'            => 'قيمة :attribute المختارة غير صحيحة.',
    'in_array'      => 'يجب أن يكون حقل :attribute موجودًا في :other.',
    'in_array_keys' => 'يجب أن يحتوي حقل :attribute على مفتاح واحد على الأقل من المفاتيح التالية: :values.',
    'integer'       => 'يجب أن يكون حقل :attribute عددًا صحيحًا.',
    'ip'            => 'يجب أن يكون حقل :attribute عنوان IP صحيحًا.',
    'ipv4'          => 'يجب أن يكون حقل :attribute عنوان IPv4 صحيحًا.',
    'ipv6'          => 'يجب أن يكون حقل :attribute عنوان IPv6 صحيحًا.',
    'json'          => 'يجب أن يكون حقل :attribute نصًا بصيغة JSON صحيحة.',
    'list'          => 'يجب أن يكون حقل :attribute قائمة.',
    'lowercase'     => 'يجب أن يكون حقل :attribute بأحرف صغيرة.',
    'lt'            => [
        'array'   => 'يجب أن يحتوي حقل :attribute على أقل من :value عناصر.',
        'file'    => 'يجب أن يكون حجم :attribute أقل من :value كيلوبايت.',
        'numeric' => 'يجب أن تكون قيمة :attribute أقل من :value.',
        'string'  => 'يجب أن يكون عدد أحرف :attribute أقل من :value.',
    ],
    'lte' => [
        'array'   => 'يجب ألا يحتوي حقل :attribute على أكثر من :value عناصر.',
        'file'    => 'يجب ألا يزيد حجم :attribute على :value كيلوبايت.',
        'numeric' => 'يجب ألا تزيد قيمة :attribute على :value.',
        'string'  => 'يجب ألا يزيد عدد أحرف :attribute على :value.',
    ],
    'mac_address' => 'يجب أن يكون حقل :attribute عنوان MAC صحيحًا.',
    'max'         => [
        'array'   => 'يجب ألا يحتوي حقل :attribute على أكثر من :max عناصر.',
        'file'    => 'يجب ألا يزيد حجم :attribute على :max كيلوبايت.',
        'numeric' => 'يجب ألا تزيد قيمة :attribute على :max.',
        'string'  => 'يجب ألا يزيد عدد أحرف :attribute على :max.',
    ],
    'max_digits' => 'يجب ألا يزيد عدد أرقام :attribute على :max.',
    'mimes'      => 'يجب أن يكون حقل :attribute ملفًا من نوع: :values.',
    'mimetypes'  => 'يجب أن يكون حقل :attribute ملفًا من نوع: :values.',
    'min'        => [
        'array'   => 'يجب أن يحتوي حقل :attribute على :min عناصر على الأقل.',
        'file'    => 'يجب ألا يقل حجم :attribute عن :min كيلوبايت.',
        'numeric' => 'يجب ألا تقل قيمة :attribute عن :min.',
        'string'  => 'يجب ألا يقل عدد أحرف :attribute عن :min.',
    ],
    'min_digits'       => 'يجب ألا يقل عدد أرقام :attribute عن :min.',
    'missing'          => 'يجب عدم إرسال :attribute.',
    'missing_if'       => 'يجب عدم إرسال :attribute عندما يكون :other هو :value.',
    'missing_unless'   => 'يجب عدم إرسال :attribute إلا إذا كان :other هو :value.',
    'missing_with'     => 'يجب عدم إرسال :attribute عند وجود :values.',
    'missing_with_all' => 'يجب عدم إرسال :attribute عند وجود :values.',
    'multiple_of'      => 'يجب أن تكون قيمة :attribute من مضاعفات :value.',
    'not_in'           => 'قيمة :attribute المختارة غير صحيحة.',
    'not_regex'        => 'صيغة :attribute غير صحيحة.',
    'numeric'          => 'يجب أن يكون حقل :attribute رقمًا.',
    'password'         => [
        'letters'       => 'يجب أن يحتوي حقل :attribute على حرف واحد على الأقل.',
        'mixed'         => 'يجب أن يحتوي حقل :attribute على حرف كبير وحرف صغير على الأقل.',
        'numbers'       => 'يجب أن يحتوي حقل :attribute على رقم واحد على الأقل.',
        'symbols'       => 'يجب أن يحتوي حقل :attribute على رمز واحد على الأقل.',
        'uncompromised' => 'ظهرت قيمة :attribute في تسريب بيانات. يرجى اختيار قيمة أخرى.',
    ],
    'present'                => 'يجب إرسال :attribute.',
    'present_if'             => 'يجب إرسال :attribute عندما يكون :other هو :value.',
    'present_unless'         => 'يجب إرسال :attribute إلا إذا كان :other هو :value.',
    'present_with'           => 'يجب إرسال :attribute عند وجود :values.',
    'present_with_all'       => 'يجب إرسال :attribute عند وجود :values.',
    'prohibited'             => 'لا يُسمح بإرسال :attribute.',
    'prohibited_if'          => 'لا يُسمح بإرسال :attribute عندما يكون :other هو :value.',
    'prohibited_if_accepted' => 'لا يُسمح بإرسال :attribute عند الموافقة على :other.',
    'prohibited_if_declined' => 'لا يُسمح بإرسال :attribute عند رفض :other.',
    'prohibited_unless'      => 'لا يُسمح بإرسال :attribute إلا إذا كان :other ضمن :values.',
    'prohibits'              => 'وجود :attribute يمنع إرسال :other.',
    'regex'                  => 'صيغة :attribute غير صحيحة.',
    'required'               => 'حقل :attribute مطلوب.',
    'required_array_keys'    => 'يجب أن يحتوي حقل :attribute على القيم التالية: :values.',
    'required_if'            => 'حقل :attribute مطلوب عندما يكون :other هو :value.',
    'required_if_accepted'   => 'حقل :attribute مطلوب عند الموافقة على :other.',
    'required_if_declined'   => 'حقل :attribute مطلوب عند رفض :other.',
    'required_unless'        => 'حقل :attribute مطلوب إلا إذا كان :other ضمن :values.',
    'required_with'          => 'حقل :attribute مطلوب عند وجود :values.',
    'required_with_all'      => 'حقل :attribute مطلوب عند وجود :values.',
    'required_without'       => 'حقل :attribute مطلوب عند عدم وجود :values.',
    'required_without_all'   => 'حقل :attribute مطلوب عند عدم وجود أي من :values.',
    'same'                   => 'يجب أن يطابق حقل :attribute :other.',
    'size'                   => [
        'array'   => 'يجب أن يحتوي حقل :attribute على :size عناصر.',
        'file'    => 'يجب أن يكون حجم :attribute :size كيلوبايت.',
        'numeric' => 'يجب أن تكون قيمة :attribute :size.',
        'string'  => 'يجب أن يكون عدد أحرف :attribute :size.',
    ],
    'starts_with' => 'يجب أن يبدأ حقل :attribute بإحدى القيم التالية: :values.',
    'string'      => 'يجب أن يكون حقل :attribute نصًا.',
    'timezone'    => 'يجب أن يكون حقل :attribute منطقة زمنية صحيحة.',
    'unique'      => 'قيمة :attribute مستخدمة من قبل.',
    'uploaded'    => 'تعذر رفع :attribute.',
    'uppercase'   => 'يجب أن يكون حقل :attribute بأحرف كبيرة.',
    'url'         => 'يجب أن يكون حقل :attribute رابطًا صحيحًا.',
    'ulid'        => 'يجب أن يكون حقل :attribute معرّف ULID صحيحًا.',
    'uuid'        => 'يجب أن يكون حقل :attribute معرّف UUID صحيحًا.',

    /*
    |--------------------------------------------------------------------------
    | Custom Validation Language Lines
    |--------------------------------------------------------------------------
    */

    'custom' => [],

    /*
    |--------------------------------------------------------------------------
    | Custom Validation Attributes
    |--------------------------------------------------------------------------
    |
    | Only the fields every project has. A module names its other fields in
    | the attributes() of its form requests, with __('Start time') literals
    | translated in its own ar.json.
    |
    */

    'attributes' => [
        'name'     => 'الاسم',
        'email'    => 'البريد الإلكتروني',
        'phone'    => 'رقم الجوال',
        'password' => 'كلمة المرور',
        'code'     => 'رمز التحقق',
    ],

];
