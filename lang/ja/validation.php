<?php

// 日本語はAI翻訳で、継続的に改善しています。
// Mensajes de validación en japonés. Mismas llaves que lang/es/validation.php,
// comprobado por tests/Unit/Idioma/ParidadDeLlavesDeIdiomaTest.php. Registro です・ます, con los términos habituales de
// las traducciones japonesas de Laravel.

return [

    /*
    |--------------------------------------------------------------------------
    | Validation Language Lines
    |--------------------------------------------------------------------------
    |
    | The following language lines contain the default error messages used by
    | the validator class. Some of these rules have multiple versions such
    | as the size rules. Feel free to tweak each of these messages here.
    |
    */

    'accepted' => ':attributeを承認してください。',
    'accepted_if' => ':otherが:valueの場合、:attributeを承認してください。',
    'active_url' => ':attributeは有効なURLではありません。',
    'after' => ':attributeには、:dateより後の日付を指定してください。',
    'after_or_equal' => ':attributeには、:date以降の日付を指定してください。',
    'alpha' => ':attributeには、アルファベットのみ使用できます。',
    'alpha_dash' => ':attributeには、英数字、ハイフン、アンダースコアのみ使用できます。',
    'alpha_num' => ':attributeには、英数字のみ使用できます。',
    'array' => ':attributeには、配列を指定してください。',
    'ascii' => ':attributeには、半角の英数字と記号のみ使用できます。',
    'before' => ':attributeには、:dateより前の日付を指定してください。',
    'before_or_equal' => ':attributeには、:date以前の日付を指定してください。',
    'between' => [
        'array' => ':attributeの項目数は、:min個から:max個の間にしてください。',
        'file' => ':attributeには、:min KBから:max KBまでのファイルを指定してください。',
        'numeric' => ':attributeには、:minから:maxまでの値を指定してください。',
        'string' => ':attributeは、:min文字から:max文字の間で入力してください。',
    ],
    'boolean' => ':attributeには、trueかfalseを指定してください。',
    'can' => ':attributeに許可されていない値が含まれています。',
    'confirmed' => ':attributeの確認が一致しません。',
    'contains' => ':attributeに必要な値が含まれていません。',
    'current_password' => 'パスワードが正しくありません。',
    'date' => ':attributeには、有効な日付を指定してください。',
    'date_equals' => ':attributeには、:dateと同じ日付を指定してください。',
    'date_format' => ':attributeの形式が:formatと一致しません。',
    'decimal' => ':attributeは、小数点以下:decimal桁で指定してください。',
    'declined' => ':attributeを拒否してください。',
    'declined_if' => ':otherが:valueの場合、:attributeを拒否してください。',
    'different' => ':attributeと:otherには、異なる値を指定してください。',
    'digits' => ':attributeは、:digits桁で指定してください。',
    'digits_between' => ':attributeは、:min桁から:max桁の間で指定してください。',
    'dimensions' => ':attributeの画像サイズが無効です。',
    'distinct' => ':attributeの値が重複しています。',
    'doesnt_end_with' => ':attributeの末尾には、次のいずれも使用しないでください: :values',
    'doesnt_start_with' => ':attributeの先頭には、次のいずれも使用しないでください: :values',
    'email' => ':attributeには、有効なメールアドレスを指定してください。',
    'ends_with' => ':attributeの末尾は、次のいずれかにしてください: :values',
    'enum' => '選択された:attributeは無効です。',
    'exists' => '選択された:attributeは無効です。',
    'extensions' => ':attributeには、次のいずれかの拡張子のファイルを指定してください: :values',
    'file' => ':attributeには、ファイルを指定してください。',
    'filled' => ':attributeに値を入力してください。',
    'gt' => [
        'array' => ':attributeの項目数は、:value個より多くしてください。',
        'file' => ':attributeには、:value KBより大きいファイルを指定してください。',
        'numeric' => ':attributeには、:valueより大きい値を指定してください。',
        'string' => ':attributeは、:value文字より多く入力してください。',
    ],
    'gte' => [
        'array' => ':attributeの項目数は、:value個以上にしてください。',
        'file' => ':attributeには、:value KB以上のファイルを指定してください。',
        'numeric' => ':attributeには、:value以上の値を指定してください。',
        'string' => ':attributeは、:value文字以上で入力してください。',
    ],
    'hex_color' => ':attributeには、有効な16進数のカラーコードを指定してください。',
    'image' => ':attributeには、画像を指定してください。',
    'in' => '選択された:attributeは無効です。',
    'in_array' => ':attributeは、:otherに含まれている必要があります。',
    'integer' => ':attributeには、整数を指定してください。',
    'ip' => ':attributeには、有効なIPアドレスを指定してください。',
    'ipv4' => ':attributeには、有効なIPv4アドレスを指定してください。',
    'ipv6' => ':attributeには、有効なIPv6アドレスを指定してください。',
    'json' => ':attributeには、有効なJSON文字列を指定してください。',
    'list' => ':attributeには、リストを指定してください。',
    'lowercase' => ':attributeは、小文字で入力してください。',
    'lt' => [
        'array' => ':attributeの項目数は、:value個より少なくしてください。',
        'file' => ':attributeには、:value KBより小さいファイルを指定してください。',
        'numeric' => ':attributeには、:valueより小さい値を指定してください。',
        'string' => ':attributeは、:value文字より少なく入力してください。',
    ],
    'lte' => [
        'array' => ':attributeの項目数は、:value個以下にしてください。',
        'file' => ':attributeには、:value KB以下のファイルを指定してください。',
        'numeric' => ':attributeには、:value以下の値を指定してください。',
        'string' => ':attributeは、:value文字以下で入力してください。',
    ],
    'mac_address' => ':attributeには、有効なMACアドレスを指定してください。',
    'max' => [
        'array' => ':attributeの項目数は、:max個以下にしてください。',
        'file' => ':attributeには、:max KB以下のファイルを指定してください。',
        'numeric' => ':attributeには、:max以下の値を指定してください。',
        'string' => ':attributeは、:max文字以下で入力してください。',
    ],
    'max_digits' => ':attributeは、:max桁以下で指定してください。',
    'mimes' => ':attributeには、次の形式のファイルを指定してください: :values',
    'mimetypes' => ':attributeには、次の形式のファイルを指定してください: :values',
    'min' => [
        'array' => ':attributeの項目数は、:min個以上にしてください。',
        'file' => ':attributeには、:min KB以上のファイルを指定してください。',
        'numeric' => ':attributeには、:min以上の値を指定してください。',
        'string' => ':attributeは、:min文字以上で入力してください。',
    ],
    'min_digits' => ':attributeは、:min桁以上で指定してください。',
    'missing' => ':attributeは指定しないでください。',
    'missing_if' => ':otherが:valueの場合、:attributeは指定しないでください。',
    'missing_unless' => ':otherが:valueでない限り、:attributeは指定しないでください。',
    'missing_with' => ':valuesが指定されている場合、:attributeは指定しないでください。',
    'missing_with_all' => ':valuesがすべて指定されている場合、:attributeは指定しないでください。',
    'multiple_of' => ':attributeには、:valueの倍数を指定してください。',
    'not_in' => '選択された:attributeは無効です。',
    'not_regex' => ':attributeの形式が無効です。',
    'numeric' => ':attributeには、数値を指定してください。',
    'password' => [
        'letters' => ':attributeには、少なくとも1文字のアルファベットを含めてください。',
        'mixed' => ':attributeには、大文字と小文字をそれぞれ少なくとも1文字含めてください。',
        'numbers' => ':attributeには、少なくとも1つの数字を含めてください。',
        'symbols' => ':attributeには、少なくとも1つの記号を含めてください。',
        'uncompromised' => '指定された:attributeは、データ漏えいで流出したことがあります。別の:attributeを指定してください。',
    ],
    'present' => ':attributeが存在している必要があります。',
    'present_if' => ':otherが:valueの場合、:attributeが存在している必要があります。',
    'present_unless' => ':otherが:valueでない限り、:attributeが存在している必要があります。',
    'present_with' => ':valuesが指定されている場合、:attributeが存在している必要があります。',
    'present_with_all' => ':valuesがすべて指定されている場合、:attributeが存在している必要があります。',
    'prohibited' => ':attributeは入力できません。',
    'prohibited_if' => ':otherが:valueの場合、:attributeは入力できません。',
    'prohibited_unless' => ':otherが:valuesのいずれかでない限り、:attributeは入力できません。',
    'prohibits' => ':attributeが入力されている場合、:otherは入力できません。',
    'regex' => ':attributeの形式が無効です。',
    'required' => ':attributeは必須です。',
    'required_array_keys' => ':attributeには、次の項目を含めてください: :values',
    'required_if' => ':otherが:valueの場合、:attributeは必須です。',
    'required_if_accepted' => ':otherが承認されている場合、:attributeは必須です。',
    'required_if_declined' => ':otherが拒否されている場合、:attributeは必須です。',
    'required_unless' => ':otherが:valuesのいずれかでない限り、:attributeは必須です。',
    'required_with' => ':valuesが指定されている場合、:attributeは必須です。',
    'required_with_all' => ':valuesがすべて指定されている場合、:attributeは必須です。',
    'required_without' => ':valuesが指定されていない場合、:attributeは必須です。',
    'required_without_all' => ':valuesのいずれも指定されていない場合、:attributeは必須です。',
    'same' => ':attributeと:otherは一致している必要があります。',
    'size' => [
        'array' => ':attributeの項目数は、:size個にしてください。',
        'file' => ':attributeには、:size KBのファイルを指定してください。',
        'numeric' => ':attributeには、:sizeを指定してください。',
        'string' => ':attributeは、:size文字で入力してください。',
    ],
    'starts_with' => ':attributeの先頭は、次のいずれかにしてください: :values',
    'string' => ':attributeには、文字列を指定してください。',
    'timezone' => ':attributeには、有効なタイムゾーンを指定してください。',
    'unique' => '指定された:attributeは、既に使用されています。',
    'uploaded' => ':attributeのアップロードに失敗しました。',
    'uppercase' => ':attributeは、大文字で入力してください。',
    'url' => ':attributeには、有効なURLを指定してください。',
    'ulid' => ':attributeには、有効なULIDを指定してください。',
    'uuid' => ':attributeには、有効なUUIDを指定してください。',

    /*
    |--------------------------------------------------------------------------
    | Custom Validation Language Lines
    |--------------------------------------------------------------------------
    |
    | Here you may specify custom validation messages for attributes using the
    | convention "attribute.rule" to name the lines. This makes it quick to
    | specify a specific custom language line for a given attribute rule.
    |
    */

    'custom' => [
        'attribute-name' => [
            'rule-name' => 'custom-message',
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Custom Validation Attributes
    |--------------------------------------------------------------------------
    |
    | The following language lines are used to swap our attribute placeholder
    | with something more reader friendly such as "E-Mail Address" instead
    | of "email". This simply helps us make our message more expressive.
    |
    */

    'attributes' => [
        'name' => '名前',
        'username' => 'ユーザー名',
        'email' => 'メールアドレス',
        'password' => 'パスワード',
        'password_confirmation' => 'パスワード（確認用）',
        'current_password' => '現在のパスワード',
        'new_password' => '新しいパスワード',
        'first_name' => '名',
        'last_name' => '姓',
        'paternal_last_name' => '父方の姓',
        'maternal_last_name' => '母方の姓',
        'phone' => '電話番号',
        'mobile_phone' => '携帯電話番号',
        'address' => '住所',
        'city' => '市区町村',
        'state' => '州・都道府県',
        'country' => '国',
        'postal_code' => '郵便番号',
        'birth_date' => '生年月日',
        'sex' => '性別',
        'gender' => 'ジェンダー',
        'age' => '年齢',
        'description' => '説明',
        'title' => 'タイトル',
        'content' => '内容',
        'date' => '日付',
        'time' => '時刻',
        'available' => '利用可能',
        'size' => 'サイズ',
        'status' => 'ステータス',
        'type' => '種類',
        'message' => 'メッセージ',
        'subject' => '件名',
        'body' => '本文',
        'file' => 'ファイル',
        'image' => '画像',
        'photo' => '写真',
        'price' => '価格',
        'amount' => '金額',
        'total' => '合計',
        'subtotal' => '小計',
        'tax' => '税',
        'discount' => '割引',
        'notes' => 'メモ',
        'comments' => 'コメント',
        'terms' => '利用規約',
        'conditions' => '条件',
        'role' => 'ロール',
        'permissions' => '権限',
    ],

];
