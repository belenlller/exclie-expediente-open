<?php

// 日本語はAI翻訳で、継続的に改善しています。
// Textos comunes de las soluciones de muestra del sitio de demostración de la edición de Japón (CatalogoDeSoluciones).

return [
    'titulo' => '課題別の解決例',
    'intro' => '公開記事などで紹介されている医療現場の課題を取り上げ、実際に動く画面で解決の一例をご紹介します。気になる項目をお選びください。',
    'inicio' => '一覧',
    'abrir' => '開く',
    'ficticio' => '表示されている患者、請求先、金額、割合、番号は、すべて架空のものです。',
    'uso' => '入力した内容は、計算にのみ使用します。実在する人の情報は入力しないでください。',
    'invalida' => '入力値が範囲外のため、サンプル値を表示しています。',
    // Tarjetas del índice (TarjetasDelIndice): el problema y su resultado. Las cifras las pone el código, desde cada corrida grabada.
    'tarjetas' => [
        'datos-unidos' => [
            'problema' => '番号の打ち間違いで検査が別の人の記録に入ると、患者数も正しく数えられなくなります。',
            'resultado' => '架空の検査:total件のうち、:bien件を正しい記録に登録、:revision件は人の確認待ち、別人の記録への登録は:mal件でした。',
        ],
        'cobros' => [
            'problema' => '請求のために同じ検査を何度も入力していると、間違いに月末まで気づかないことがあります。',
            'resultado' => '入力は一度だけ。架空の1か月分:n件の締めで実施・計上・請求の金額を照合し、差額はありませんでした。',
        ],
        'mudanza' => [
            'problema' => '新しいシステムへの移行が途中で止まると、検査の重複や欠落に気づかないことがあります。',
            'resultado' => 'ランダムな位置で中断し、再開した:veces回の取り込みのうち、:iguales回が中断なしと同じ結果になりました。',
        ],
        'avisos' => [
            'problema' => 'モニタのアラームが鳴りすぎると、大事な通知を見分けにくくなります。',
            'resultado' => 'シミュレーションの一晩で、:antes件の通知候補が:avisos件になりました。それぞれに理由が付きます。',
        ],
        'ia-sin-esperas' => [
            'problema' => '質問のたびにAIが資料を検索すると、回答が始まるまで待たされます。',
            'resultado' => '質問後に検索し、完成後に表示する方式と比べ、回答の表示開始は:sin秒から:con秒に短縮（:n回の中央値）。根拠となる資料も示します。',
        ],
        'llenar-bien' => [
            'problema' => '急いで入力すると、誤りや空欄が生じやすくなります。',
            'resultado' => '意図的に入れた:total件の誤りのうち、警告なしで通ったのは、空欄から入力する画面で:antes件、新しい画面で:con件でした。プログラムによる測定で、人による検証はまだ行っていません。',
        ],
        'todos-conectados' => [
            'problema' => '複数のシステムが中央の1つに頼っていると、それが止まったとき、全体のデータのやり取りも止まります。',
            'resultado' => '各社が相手と直接やり取りします。1台のコンピューターでの試験で、プログラムを:cortes回強制終了しました。届くはずの:total件のうち、消失は:perdidas件、重複は:repetidas件でした。',
        ],
    ],
    'problema' => '課題',
    'resultado' => '結果',

    // Con qué se midió.
    'equipo' => '10コアのCPU',
    'modelo' => 'Claude Opus 5.6',
];
