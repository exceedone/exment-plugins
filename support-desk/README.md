# Exment Plugin Support Desk（サポートデスク）

**[日本語](#japanese)** | **[English](#english)**

---

<a id="japanese"></a>

## これは何か

IT サポートと問い合わせの窓口を 1 つにまとめる Exment プラグイン、サポートデスクです。お客様からの依頼（メール・受付フォーム・電話）と、監視やエラーログで見つけた問題を「チケット」で管理し、**進み具合をお客様とログインなしで共有**します。

1.1.0 で名前を変えました：ExmentITSupport（ITサポート）→ **ExmentSupportDesk（サポートデスク）**。内部名・URL・テーブルの名前（`its_` → `sd_`）・uuid も新しくなったので、前の名前の版とは別のプラグインです（前の名前の版からのデータの引き継ぎはありません）。

| フォルダ | プラグイン | ダウンロード |
|---|---|---|
| [`ExmentSupportDesk/`](ExmentSupportDesk/) | Exment Plugin Support Desk（サポートデスク） — 内部名 `ExmentSupportDesk`・URL `/admin/plugins/exment_support_desk` | 1.1.0（新しい名前で最初の版） |

- 動く Exment: 7.0 以上（PHP 8.2）
- 追加の PHP 拡張は要りません（IMAP もメールの解析もプラグインの中で行います）
- AWS など特定のクラウドに頼りません。メールは IMAP、保存は Exment のファイル保存を使います

## できること

| 分野 | できること |
|---|---|
| 担当者の画面 | 専用の**受付箱**（左に受付箱の種類と件数・中にチケット一覧・右に会話と項目の 3 列）。チケットを切り替えてもページを読み直さない。キーボード操作（`J`/`K` 上下・`R` 返信・`N` 社内メモ・`Ctrl+Enter` 送る・`A` 自分が担当・`E` 解決・`?` 一覧）。下書きの自動保存・ダークモード・スマホ表示 |
| 受付 | **メール**（IMAP で 5 分ごとに受信。ISO-2022-JP・Shift_JIS・添付ファイルに対応）、**受付フォーム**（ログインなし・FAQ を先に案内）、**電話・来訪**（担当者が登録）、**監視・エラーログ**（API。同じエラーは 1 件にまとめて回数を数える）、**IT 資産の期限**（保守・ライセンス・ドメイン・証明書の期限が近づくと自動で起票） |
| やりとり | お客様への返信はメールで届き、お客様がそのまま返信すると同じチケットに入る（件名の番号と Message-ID の両方で照合）。引用部分は自動で取り除く。**社内メモ**はお客様に見えない。**定型文**（差し込み可）、**ナレッジの候補**を返信欄の横に表示 |
| 二重対応の防止 | ほかの担当者が同じチケットの返事を書いていると、画面に表示 |
| お客様との共有 | **ログインなしのリンク**（チケット 1 件だけが見える・推測できない番号・期限と取り消し・開いた記録）。大事なチケットは**確認のコード**（登録のメールに 6 桁）。**自分の依頼の一覧**はメールアドレスを入れるとリンクが届く。ログインするお客様は**顧客ポータル**（会社の管理者は会社のチケットすべて） |
| SLA | お客様ごとの SLA（最初の返事・解決の目安を優先度ごとに）。**営業時間と祝日で数える**（日本の祝日は自動で入る）。**お客様の返事待ちの間は時計を止める**。期限が近い・超えたら担当者に通知 |
| 自動化 | 種類ごとの担当者、または対応中が少ない人に自動で割り当て。返事待ちのお願いメール → 自動で解決 → 自動で完了。解決したら満足度（5 段階）を聞く |
| ナレッジ（FAQ） | 公開した記事はお客様の FAQ ページと受付フォームに出る。チケットからワンクリックで下書き。「役に立った」の数と閲覧数 |
| IT 資産 | お客様の PC・サーバー・ライセンスなどを登録し、チケットとつなぐ |
| レポート | 受付・解決・SLA 達成率・最初の返事までの時間・満足度・受付の方法・種類・担当者ごと。**お客様ごとの作業時間と契約時間の比較**（月の報告に）・CSV |
| 検索 | 件名・本文・やりとり・メール・番号の**部分一致**、スペースで AND、タグは AND / OR を選べる |
| カスタマイズ | すべて Exment の標準テーブルなので、**項目・画面・一覧・ワークフロー・API を Exment の画面で自由に変えられる**。チケットのボード（カンバン）も付いています |

## 他社のヘルプデスクとのちがい

ITreview の「ヘルプデスクツール」カテゴリー（2026 年 11 月、51 製品・409 件）の上位製品（Zendesk・ChatPlus・Service Cloud・メールワイズ・楽楽自動応対・LMIS・Re:lation・Tayori・Jira Service Management など）の機能と口コミを調べ、多かった不満に答える形で作りました。

| 口コミで多かった不満 | このプラグイン |
|---|---|
| 設定・構築が難しい（いちばん多い） | ボタン 1 回のセットアップで、テーブル・メニュー・権限・SLA・種類・定型文・FAQ の例まで入る。すぐ使える |
| 型が決まっていて変えられない・API 連携が個別開発 | Exment のテーブルなので、項目・画面・ワークフロー・REST API をノーコードで変えられる |
| 部分一致で探せない・タグの AND/OR がない | 部分一致・やりとりの中まで検索・タグの AND/OR |
| ユーザー数課金・ストレージ課金・AI が別料金 | OSS のプラグイン。担当者の人数で料金が増えない。ファイルは自社の Exment に保存 |
| 日本語の資料・国内サポートが少ない | 画面・メール・祝日・ISO-2022-JP のメールまで日本向け |
| ダッシュボードが手動更新 | レポートは開いたときにその場で計算 |
| 対応時間の自動計測が実際と合わない | 作業時間は返事ごとに担当者が入れる（お客様ごとに合計して契約時間と比べる） |
| 二重返信・対応漏れ | 返事を書いている人の表示・「お客様から返事」の受付箱・SLA の通知 |
| お客様に進み具合を伝えにくい（多くの製品はメールだけ、またはポータルへのログインが必要） | **ログインなしのリンク**と**ログインありのポータル**の両方。どちらでも同じチケット |
| IT 資産と結びつかない（資産管理があるのは一部の製品だけ） | IT 資産のテーブルと、期限の自動起票 |
| 監視のアラートで問い合わせが埋まる | 同じエラーは 1 件にまとめて回数を数える。最初はお客様に見せない |

## 入れ方

1. **管理者設定 → プラグイン** で zip をアップロードします。
2. メニューの **サポートデスク → チケット**（グループのない Exment では **サポートデスク**。または `/admin/plugins/exment_support_desk`）を開き、**セットアップする** を押します。
3. **設定** で、受付用のメールボックス（IMAP）と窓口のアドレスを入れて保存し、**IMAP につながるか試す** を押します。メールの送信は Exment の **システム設定 → メール** を使います。
4. 担当者を役割グループ **サポートデスク 担当者** に入れます。ログインするお客様は **サポートデスク お客様** に入れ、**お客様の担当者** の「Exment のユーザー」でつなぎます。
5. お客様には窓口の URL（`https://あなたの Exment/support`）を案内します。

**1.1.1 から / Since 1.1.1**: `plugins.plugin_types` が 1 つの種類だけのサイト（zip をアップロードせずにファイルを入れかえたサイト）でも、すべての画面がエラーになることがなくなりました（`Plugin` がページそのものになりました）。バッチとイベントには行の更新が要るので、ファイルを入れかえるのではなく、zip をアップロードしてください。A site whose `plugins.plugin_types` lists one type only (files replaced without uploading the zip) no longer fails on every page (`Plugin` is now the page itself); the batch and the event still need the row updated, so upload the zip rather than replacing the files.

**1.1.2 から / Since 1.1.2**: 受付箱のチケットの「試用キー」の説明の文を見直しました。The wording of the note under 試用キー (trial key) on a ticket in the desk is revised.

**1.2.0 から / Since 1.2.0**: 担当者の画面とお客様の窓口が、英語でも出るようになりました。ユーザーごとの Exment の言語で出ます（日本語か英語。ほかの言語では英語）。ログインのない窓口のページ（`/support`、チャットの窓、通話のページ）は、来た人の言語で出ます（ページの下の「日本語 / English」で選んだ言語、Exment のログイン画面の言語、ブラウザーの言語の順。どれもなければサイトの言語）。データに書く名前とメールは日本語のままです。設定の画面で、窓口のアドレスの例がコードのまま出ていたのをなおしました。The agent screens and the customer portal are now in English too: they follow each user's Exment language (Japanese or English; other languages show English). The pages without login (`/support`, the chat window, the call page) follow the visitor's language: the one chosen with 日本語 / English under the page, then the language of Exment's login page, then the browser's language, else the site's language. Names written into the data and the mails stay Japanese. The settings page no longer shows code in the example of the portal address.

**1.3.0 から / Since 1.3.0**: ドイツ語・スペイン語・韓国語・ベトナム語・中国語でも、すべての画面とメッセージがその言語で出るようになりました。メニューの「サポートデスク」、テーブル・列の名前と説明、選択肢（状態・優先度など）、チケットのボード、受付箱の種類も、ユーザーごとの言語で出ます（Exment 7.3。前からのサイトは、更新のときに、サイトが名前を変えていないものにだけ付けます）。機能の管理のプラグインの説明も、言語に合わせて出します（Exment 7.3.0 から）。セットアップで入れる最初のデータ（受付箱・SLA・定型文・ナレッジ）と役割グループの名前は日本語のままです。Every screen and message is now also in German, Spanish, Korean, Vietnamese and Chinese. The menu "サポートデスク", the names and descriptions of the tables and columns, the choices (statuses, priorities and so on), the ticket board and the kinds of the boxes follow each user's language (Exment 7.3; a site set up before gets them on the update, except what the site renamed). The description in Feature management follows the language too (from Exment 7.3.0). The first data the setup puts in (boxes, SLA, templates, knowledge) and the names of the role groups stay Japanese.

**1.3.2 から / Since 1.3.2**: 画面の日本語を、ふつうの IT・業務の言葉にそろえました（「役割グループ」は Exment のとおり）。セットアップで作る最初のデータ（SLA・受付の箱・テンプレート・ナレッジ）は、セットアップする人の言語で作ります。すでにセットアップしたサイトの列の名前や選択肢は、前の日本語のままです（新しくセットアップしたときだけ新しい言葉になります）。The Japanese of the screens in ordinary IT and business words (役割グループ as in Exment). The first data of the setup (SLA, boxes, templates, knowledge) is made in the language of the person who sets it up. On a site set up before, the column names and choices keep their old Japanese.

**1.3.3 から / Since 1.3.3**: 設定の「お客様との通話のサーバー（STUN / TURN）」にサイトの外のサーバーがあるとき、欄の下と、通話の最初（ブラウザーごとに 1 回）に知らせます。欄が空（初期値）のときは何も出ません。When the call server setting names a server outside the site, a notice is shown under the field and, once per browser, when a call starts; nothing when it is empty (the default).

**1.3.4 から / Since 1.3.4**: 設定の画面の「監視・エラーログから起票」（送り元）を、設定と右の列の下に、ページの幅いっぱいで出します（右の列でせまくなっていました）。ブラウザーのタブに、ページの名前を出します（サイトの名前だけでした）。プラグインの状態（最後のバッチ・最後のメールの確認）を残すとき、プラグインを更新したことにしません。5 分ごとのバッチは、セットアップの前と受付箱を使わない間は動きません（Exment 7.3.6 以降（7.3）または 7.4.0 以降。それより前の Exment では今までどおり動きます）。プラグインのテーブルに残す秘密（`sd_tokens`・`sd_intake_sources`）を Exment 7.3.1 の `php artisan exment:app-key` に伝えるので、APP_KEY を変えても読めなくなりません。On the settings page, the senders (tickets from monitoring and error logs) are shown in the full width, under the settings and the side column (they were squeezed in the side column). The browser tab shows the name of the page (it was only the name of the site). The plugin's state (last batch, last mail check) is saved without marking the plugin as updated. The five-minute batch is not started while the desk is not set up or not used (with Exment 7.3.6 or later on 7.3, or 7.4.0 or later; an older Exment starts it as before). The secrets kept in the plugin's own tables (`sd_tokens`, `sd_intake_sources`) are told to Exment 7.3.1's `php artisan exment:app-key`, so that APP_KEY can be changed without losing them.

**1.3.5 から / Since 1.3.5**: 8.0 でも動くよう、対応する版の範囲を広げました（7.2 以上・9.0 未満）。返信の下書きを AI が書けるようにしました（Exment の BYO AI）。AI のワーカーが、チケットの返信の下書きと AI のメモを書きます。下書きは受付箱の返信の欄に入り、AI が書いたものは社内メモに写します。設定で、AI のワーカーと、お客様からの新しいチケットで自動で頼むかを選びます。グループ「サポートデスク」の中のメニューの項目を「チケット」にしました（7 つの言語。サポートデスクのままの項目は、テーブルの更新で新しい名前になります）。PHP 8.5 で、受付箱を queue・group なしで開いたときに、非推奨の警告が記録されなくなりました。設定の保存のバーに印を付け、右下に浮かぶボタン（サイトのヘルプのチャットなど）がその上に動くようにしました。 Works with Exment 8.0 too: the range of supported Exment versions is widened (7.2 or later, before 9.0). The draft of the reply by the AI (Exment's BYO AI): an AI worker writes the reply draft and an AI memo of a ticket; the draft is put in the reply on the desk, and what the AI wrote is copied to an internal note. The settings choose the AI worker and whether new tickets from customers are asked automatically. The desk's entry in the menu group 「サポートデスク」 is 「チケット」 (Tickets) in every language; an entry still named サポートデスク gets the new name on the update of the tables. On PHP 8.5, opening the desk without `queue` or `group` no longer logs a deprecation. The Save bar of the settings is marked so a floating button at the bottom right (such as a site's help chat) moves above it.

**1.3.7 から / Since 1.3.7**: 暗号化して保存する列の値（Exment 7.3.0 以降）を、担当者の画面・知らせでも伏せ字で表示します。フォームでは空で開き、空のまま保存すれば前の値が残ります。お客様本人のページでは、その方の問い合わせの件名・内容・やりとりの本文・名前を、今までどおりそのまま表示します。Exment 本体もあわせて更新してください。The values of encrypted columns (Exment 7.3.0 or later) are shown masked on the agents' screens and in the notices too. In a form such a field opens empty: left empty, the value stays. On the customer's own pages, the subject and the text of their inquiry, the messages and the names are shown as they are, as before. Please update Exment too.

**1.3.8 から / Since 1.3.8**: 前のチケットをまとめて取り込んだとき（CSV・Excel・API）に、満足度や催促のメールを送らないようにしました。取り込んだあとに返信したり、状態を変えたりしたチケットは、今までどおり送ります。Tickets that are brought in (CSV, Excel, API) no longer send the rating and reminder mails to the customers. Once you answer such a ticket or change its status, it mails as before.

**1.3.6 から / Since 1.3.6**: 機能がオフのあいだはメニューに出さず、開いたら理由を出します（管理者には機能の管理へのリンク）。While the feature is off, the menu item is hidden, and opening the page shows why (with a link to the feature management for admins).

**1.3.1 から / Since 1.3.1**: まだセットアップしていないサイトでも、左のメニューの「サポートデスク」をユーザーごとの言語で出します（1.3.0 ではセットアップのあとだけでした）。On a site not set up yet, the menu entry "サポートデスク" also follows each user's language (in 1.3.0 only after the setup).

左のメニューは、グループ **サポートデスク** の中の **チケット** 1 つだけです（開くと受付箱。グループのない Exment では、上の **サポートデスク**）。チケット表・ナレッジ・お客様・連絡先・IT 資産・定型文は受付箱の上のメニューから、すべてのテーブル（チケットの種類・SLA も）は **設定** の「テーブル・権限」から開きます。1.0.6 までの「サポートデスク」のフォルダー（受付箱とテーブル 8 つ）は、1.0.7 に上げたあと、最初に受付箱を開いたとき（またはセットアップの「テーブルを更新」）に 1 つにまとまります。管理者が自分で足したメニューは残ります。

1.0.9 からは、セットアップの前でも左のメニューに **サポートデスク** を出します（Exment 7.2.1 では機能の分類 `it_support` のグループの下）。見えるのはシステム管理者だけで、開くとセットアップの画面です。ほかの人には、セットアップが終わるまで出ません。セットアップのあとも同じメニュー 1 つです（`support-desk/tools/test-menu-before-setup.php` で試せます）。

**1.1.0 から / Since 1.1.0**: 上のメニューの右に「マニュアル」を足しました。ユーザーの言語（日本語・ベトナム語、ほかは英語）で、exment.net のこのプラグインのマニュアルを新しいタブで開きます。Exment 7.2.4 以降では、画面の右上の「？」も、このプラグインの画面ではこのマニュアルを開きます。
5 分ごとのバッチは、することがないとき（セットアップの前・受付箱を使わないとき）も成功（終了コード 0）で終わります。前は 1 で、そのたびにエラーのログが出ていました。エラーのときは今までどおり失敗です。

**1.4.0 から / Since 1.4.0**: 設定に「迷惑な依頼とウイルスの対策」を足しました（初めは使わない）。**会社のメールアドレスからだけ受け付ける**: フリーメール・携帯電話・プロバイダー・使い捨てのアドレスからの新しい依頼を断ります（受付フォーム・製品の依頼・チャット・メール。一覧は `Portal/Company.php`）。「お客様の担当者」に登録したアドレスは受け付けます。箱のウェブフォームは Exment が書き込むので、断らずに「完了」・タグ「迷惑メール」でしまいます。**添付ファイルのウイルス検査**: Microsoft Defender（Windows）か ClamAV の clamd（`INSTREAM`）で、保存する前にサーバーの中で検査します。見つかったファイルと、検査できなかったファイルは保存しません（検査が止まると、添付はすべて断ります）。clamd の `StreamMaxLength` は 25 MB 以上にしてください。 / Settings to refuse free and disposable mail, and to scan the files on the server (Microsoft Defender or clamd) before they are kept; a file that cannot be scanned is refused. Both are off at first.

**1.1.0 から / Since 1.1.0**: 「申請メニュー」を足しました（設定の「自動で進める」の「申請メニュー」、初めは使わない）。お客様の窓口の受付フォームに、アカウントの問題・パスワードの再設定・PC の貸し出し・ソフトのインストール・アクセスの申請などを並べ、それぞれの項目（「項目名|種類|必須|選択肢」を 1 行に 1 つ）で受け付けます。設定の「ひな形を入れる」で 5 つのひな形が入ります。「承認がいる」と「承認する人」を決めた申請は、保留のまま承認を待ち、承認する人にベルとメールで知らせます。承認の画面（`/support/approval/{番号}`、Exment へのログインが要ります）で承認すると対応を始め、却下すると完了にして依頼した人にメールで知らせます。承認する人は、サポートデスクの担当者でなくてかまいません（Exment のユーザーであれば）。`support-desk/tools/test-catalog.php` で試せます。

**1.1.0 から / Since 1.1.0**: メールの送る元のアドレスは、窓口のアドレス → `MAIL_FROM_ADDRESS` → Exment の「システム設定 → メール」の送信元 → 最初のシステム管理者のメールアドレス、の順に決めます（担当者への知らせのメールにも付けます）。どれもないときは、設定の画面に出します。担当者の列を「複数」にしたサイトでは、知らせは担当者みんなに届きます。

**1.1.0 から / Since 1.1.0**: 「問題」を足しました（設定の「自動で進める」の「問題」、初めは使わない）。同じ原因のチケットを 1 つの問題（PRB-00001 のような番号）にまとめ、起きていること・原因・回避のしかた・解決のしかたを書きます。受付箱のチケットの右の「問題」から、番号でつなぐ・このチケットから作る・外すができます。問題の画面で、つないだ開いているチケットをまとめて「解決」にし（社内のメモに解決のしかたを書きます。お客様へのメールは送りません）、原因・回避・解決からナレッジの下書きを作れます。上のメニューに「問題」が出ます。`support-desk/tools/test-problems.php` で試せます。

**1.1.0 から / Since 1.1.0**: SLA のエスカレーションを段階に分けられるようにしました（設定の「SLA のエスカレーション」、初めは使わない）。期限までの時間の 75%（変えられます）で担当者へ、期限を過ぎたらリーダーへ、さらに 60 分（変えられます）過ぎたら管理者へ、それぞれ 1 回だけ知らせます。知らせ方は、画面のベル・メール・Teams のワークフロー・LINE WORKS（Exment 7.3 以降）・Webhook（JSON）から選びます。優先度が変わるなどで期限が変わると、はじめからやり直します。使うあいだは、今までの「まもなく期限」「超過」の 1 回の知らせのかわりになります。

**1.1.0 から / Since 1.1.0**: The two entries in Feature management are also in Vietnamese, Simplified Chinese, Korean, German and Spanish (`resources/lang/vi`, `zh_CN`, `ko`, `de`, `es`), shown in the language of each user (Exment 7.2.5); another language reads English.
機能の管理に出る 2 つの入口の名前と説明に、ベトナム語・中国語（簡体字）・韓国語・ドイツ語・スペイン語を足しました。ユーザーごとの言語で出ます（Exment 7.2.5）。ほかの言語では英語です。

**Languages / 言語**: The agent screens and the customer portal are shown in each user's Exment language, in Japanese or English (other languages show English). The names the setup writes into the data (tables, columns, choices, box names, templates and examples) stay Japanese, and the mails to customers are still written in Japanese.
担当者の画面とお客様の窓口は、ユーザーごとの Exment の言語で、日本語か英語で出ます（ほかの言語では英語です）。セットアップがデータに書く名前（テーブル・列・選択肢・受付箱の名前・定型文や例）と、お客様へのメールは、今までどおり日本語です。

自動処理（メールの受信・SLA・返事待ち・完了・資産の期限）は 5 分ごとに動きます。Exment のスケジューラー（`php artisan schedule:run` を cron で毎分）が動いている必要があります。

### 機能の管理（機能の管理の入った Exment で）

Exment の **管理者設定 → 機能の管理** に、サポートデスクの入口が 2 つ出ます。オフの入口は、URL を直接開いても「見つかりません」になり、裏の処理も動きません。データは消えません。

| 機能 | 中身 |
| --- | --- |
| サポートデスク：受付箱 | 担当者の画面（受付箱・ダッシュボード・設定・セットアップ）、5 分ごとの処理、保存のときのチケットの決まり。使える役割グループを選べます（システム管理者はいつでも使えます）。**セットアップの前に、まずこれをオンにします** |
| サポートデスク：お客様の窓口 | ログインなしの `/support`、メールに入れる進み具合のリンク、メールの受信と `/support/intake/mail`、監視からの起票 `/support/intake/alert`、Exment の「自分の依頼」。**受付箱がオンのときだけ動きます** |

機能は入口の門で、サポートデスクの **設定**（メールを受信する・お客様の窓口を使う など）はその中の細かい設定です。両方がオンのときに動きます。機能の管理のない Exment では、今までどおり全部使えます。機能の管理の入った Exment では、機能はどれも、はじめはオフです。

受付箱を「使わない」にすると、メニューの「サポートデスク」も消えます。チケットなどのテーブルはデータとして残り、Exment のふつうのテーブルとして URL（`/admin/data/sd_ticket` など）や **管理者設定 → カスタムテーブル** から開けます。メニューに出したいときは、**管理者設定 → メニュー** でテーブルを足してください。見せたくないときは、役割グループでテーブルの権限を外してください。

### 製品の公開ページとサポート管理（1.4.0 から）

機能の管理で「サポートデスク：製品の公開ページと管理」をオンにし、セットアップの「テーブルを更新」を押すと使えます（初めはオフです）。

| 公開ページ（ログインなし） | すること |
| --- | --- |
| `/support/inquiry` | 製品か「その他」を選んで問い合わせ。ファイルも付けられます（5 つまで）。チケットになります。この機能がオンの間、前の受付フォーム `/support/request` を開くとここに移ります（申請メニューの項目 `?item=…` だけは前のフォームで開きます） |
| `/support/quote` | 数量を入れて見積を依頼。単価のない製品はチェックだけで選び、内容を「ご要望・構成など」に書いてもらいます。単価のある製品だけなら、メールで届く 6 桁のコードを確かめたあと、見積書の PDF をその場でダウンロードでき、ない製品を含むと担当者に回ります |
| `/support/trial` | メールで届く 6 桁のコードを確かめてから、トライアルキーとライセンス証書を発行。1 つの製品につき 1 企業 1 回だけ（メールアドレスの @ より後ろで会社を見分け、Gmail などのフリーメールはアドレスごと）、期限は 1 か月 |
| `/support/apply` | 上の 3 つは同じページのタブです。複数のタブに入力すると、お客様の情報の入力と送信は 1 回で、まとめて受け付けます |

- 書類（見積書・証書・担当者が送る書類）は、どれもメールの確認コードを入れないとダウンロードできません。リンクは 5 分だけ、コードを入れたブラウザーでだけ使え、過ぎると消えます。PDF は保存せず、そのつど作ります。
- 「サポート管理」には、問い合わせ・見積依頼・ライセンスキー・保守の一覧があります。見積から注文書・納品書・請求書を作り、メールで案内できます（24 時間有効なページを開き、確認コードを入れてもらいます）。
- 保守は CSV（契約番号と顧客の列が必要）を取り込めます。期間の列がない CSV では、期間は手で入れます。
- 製品・エディション・単価・証書の「製品個別条件」は「製品の設定」（表「製品・サービス」）で決めます。
- 発行元は Exment の「発行元の設定」（ロゴも）を使い、なければこのプラグインの設定を使います。
- 「製品の設定」で「年間保守の率（%）」を入れた製品は、見積で「製品のみ」「製品＋年間保守」「年間保守のみ」を選べます（1 年分＝単価 × 率）。すでに製品をお持ちのお客様は、保守だけの見積を依頼できます。
- 公開ページの依頼は、すべてチケットになります。担当者の対応がいるもの（問い合わせ、担当者が作る見積、キーを自動で発行できなかった申請）は「対応が必要」に入ります。自動で終わったもの（自動の見積書、発行したトライアルキー、2 回目の申し込み）は、状態「解決」・段階「自動対応済み」で記録だけ残し、アンケートのメールは送りません。見積の受注・失注の集計にも入りません。お客様が返信すると、もう一度開きます。 受付箱の左の「依頼の種類」（お問い合わせ・見積依頼・トライアルキー）は、自動対応済みのものも状態に関係なく、新しい順に出します。
- 会社ごとの割引は、表「お客様（会社）」の「メールのドメイン」と「見積の割引率（%）」で決めます。そのドメインのアドレスで頼まれた自動の見積は、製品も年間保守も割引後の単価になり、見積書には「標準単価」と「販売単価」の両方が載ります（1 円未満は切り捨て）。公開ページには割引を表示しません。
- 見積書・注文書・納品書・請求書は 1 ページ 18 行の様式です。明細に「標準単価」と「備考」を書けます。
- 角印は「発行元の設定」の画像を使います。押せるのは、そこで決めた役割グループの人とシステム管理者だけです。その人が見積書・納品書・請求書を作ると入り、見積の画面で付け外しできます。公開ページで自動で作る見積書には入りません。設定の「公開ページの見積書の角印」をオンにすると、その後に作られるものに入り、見積の画面で外せます。
- **日本語フォントを設定してください。** `.env` の `EXMENT_DOCUMENT_FONT_FILE_JA` に .ttf の場所を書きます。ないと、表示ソフトによっては PDF の日本語が出ません。
- キーの作り方はこのプラグインには入っていません。別のプラグインが `exment_support_desk.trial_key_issuer` という名前で `issue(string $productCode, string $edition, Carbon $expiresOn): string` を持つものを登録します。ないあいだ、申請は「担当者の対応待ち」になります。

### 監視の道具とつなぐ（監視・エラーログから起票する）

**1.1.0 から / Since 1.1.0**: Zabbix・Mackerel・Prometheus Alertmanager・Azure Monitor の知らせを、そのまま受けられるようにしました。送り元ごとのキー、復旧の知らせで閉じる、IT 資産につなぐ、ばたつきをまとめる、も足しました。

送り先の URL は 1 つです：`https://あなたの Exment/support/intake/alert`。受付箱と「お客様の窓口」の機能がオンのときだけ動きます。

#### 1. 送り元を作る
1. サポートデスクの **設定** →「監視・エラーログから起票」の **送り元** で、監視の道具を選び、名前を入れて **送り元を作る** を押します。
2. **キー** と **署名の秘密** が 1 回だけ出ます。控えてください（Support Desk にはハッシュだけが残ります。なくしたら **キーを作り直す**）。
3. 送り元の設定を決めて、**使う** にして **保存** します。作ったばかりの送り元は「使わない」です。

| 設定 | 中身 | はじめ |
|---|---|---|
| 使う | このキーで受けるか | 使わない |
| 復旧の知らせ | 「復旧しました」を書くだけ／書いて「解決」にする／書いて「完了」にする | 書くだけ |
| ばたつき | 復旧（解決・完了）のあと、この分のうちにまた起きたら、新しいチケットにせず同じチケットを開け直す（タグ「ばたつき」）。0 でしない | 30 分 |
| IT 資産 | ホスト名・IP アドレスで IT 資産を探して、チケットにつなぐ。資産にお客様があれば、チケットのお客様にもする | つなぐ |
| 署名 | 署名のない知らせを受けない（汎用と Zabbix だけ。下の 7） | 署名なしも受ける |
| 送り元の IP | ここに書いたアドレス・範囲（`192.0.2.0/24`）からだけ受ける。空はどこからでも | 空 |

- キーの送り方は 4 つです。道具に合うものを使います：ヘッダー `X-SD-Key: キー`、`Authorization: Bearer キー`、URL の Basic 認証（`https://sd:キー@あなたの Exment/support/intake/alert`）、URL の `?key=キー`。URL に入れるときは、アクセスログに残ることがあるので、送り元の IP もしぼってください。
- 送り元を **消す** と、そのキーはすぐ使えなくなります。できたチケットは残ります。
- 同じ問題（下の「同じ問題とみなすもの」）は 1 件にまとめ、回数を数えます（2・10・100・1000 回目にメモ）。できたチケットは、はじめはお客様に見せません。
- 「復旧しました」のメモは、ばたつきの分（1 分より短いときは 1 分）に 1 回だけ書きます。開いているチケットがない復旧の知らせは、何もしません。

#### 2. Zabbix（6.0 以降）
1. Zabbix の **通知 → メディアタイプ → 作成**：タイプ **Webhook**。スクリプトに `support-desk/tools/zabbix/exment-support-desk-webhook.js` の中身を貼ります。
2. パラメーター（名前 = 値）：`sd_url` = 上の URL、`sd_key` = キー、`sd_secret` = 署名の秘密（署名を使わないときは空）、`event_value` = `{EVENT.VALUE}`、`event_id` = `{EVENT.ID}`、`trigger_id` = `{TRIGGER.ID}`、`subject` = `{ALERT.SUBJECT}`、`message` = `{ALERT.MESSAGE}`、`host` = `{HOST.HOST}`、`host_ip` = `{HOST.IP}`、`event_severity` = `{EVENT.SEVERITY}`、`event_nseverity` = `{EVENT.NSEVERITY}`、`event_tags` = `{EVENT.TAGS}`、`event_opdata` = `{EVENT.OPDATA}`、`event_url` = `{$ZABBIX.URL}/tr_events.php?triggerid={TRIGGER.ID}&eventid={EVENT.ID}`（`{$ZABBIX.URL}` はグローバルマクロで作ります）。お客様が決まっているときは `customer` = お客様コード。
3. **タグの処理**（Process tags）をオンにすると、問題にタグ `sd_ticket` = チケット番号が付きます。
4. メッセージのテンプレートに「問題」と「問題の復旧」を作ります。ユーザーのメディアにこのメディアタイプを足し、アクションの「実行内容」と「復旧時の実行内容」で送ります。
- 同じ問題とみなすもの：トリガーの ID。

#### 3. Mackerel
1. Mackerel の **チャンネル → 通知グループ** で **Webhook** のチャンネルを作ります。
2. URL に `https://sd:キー@あなたの Exment/support/intake/alert`（Basic 認証）か `…/support/intake/alert?key=キー` を入れます。Mackerel の Webhook には署名がありません。送り元の IP に Mackerel の送信元のアドレスを書くと安全です。
3. 通知する内容は「アラート」です。ほかの知らせ（テストなど）は受けても何もしません。
- 同じ問題とみなすもの：ホスト（外形監視などホストがないときはアラートの種類）と、監視の名前。`status` が `ok`、または `isOpen` が `false` の知らせを復旧とみなします。

#### 4. Prometheus Alertmanager
```yaml
receivers:
  - name: exment-its
    webhook_configs:
      - url: https://あなたの Exment/support/intake/alert
        send_resolved: true
        http_config:
          authorization:
            type: Bearer
            credentials: キー
```
- 1 回の知らせに入っている、いくつかのアラート（50 まで）を 1 つずつ扱います。
- 同じ問題とみなすもの：アラートの `fingerprint`（ラベルから作られる印）。ホストは `instance`（ポートを除く）、`host`・`hostname`・`nodename` のラベル。件名は注釈の `summary`、なければ `alertname`。重要度はラベルの `severity`、お客様はラベルの `customer`。

#### 5. Azure Monitor
1. **アクショングループ** に **Webhook** のアクションを足します。URI は `https://あなたの Exment/support/intake/alert?key=キー`。**共通アラートスキーマを有効にする** を「はい」にします。
2. アラートルールで、そのアクショングループを使います。
- 同じ問題とみなすもの：アラートルールと対象のリソース。`monitorCondition` が `Resolved` の知らせを復旧とみなします。重要度は Sev0 → 緊急、Sev1 → 高、Sev2 → 中、Sev3・Sev4 → 低。ホストは `configurationItems` の 1 つめ。

#### 6. 汎用（JSON）・アプリのログ
```sh
curl -X POST https://あなたの Exment/support/intake/alert \
  -H "X-SD-Key: キー" \
  -H "Content-Type: application/json" \
  -d '{"title":"Disk full on web01","source":"web01.example.co.jp","severity":"error","detail":"/var 98%"}'
```

| 項目 | 意味 |
|---|---|
| `title`（必須） | 件名 |
| `source` | 発生元（ホスト名・URL）。ドメインがお客様の「メールのドメイン」と合えば、そのお客様のチケットになる。IT 資産を探すのにも使う |
| `ip` | IP アドレス（IT 資産を探す） |
| `severity` | critical / error / warning / info … → 優先度 |
| `status` | `resolved`・`ok`・`recovered` などで復旧 |
| `fingerprint` | 同じ問題をまとめる印（なければ、発生元と件名の数字を除いたものから作る） |
| `customer` | お客様コード |
| `url` | 監視の画面への URL（http・https だけ） |

#### 7. 署名（汎用・Zabbix）
送り元の「署名」をオンにすると、次の 2 つのヘッダーがない知らせ、合わない知らせ、5 分より前・後の知らせを受けません。
- `X-SD-Timestamp`: 送る時刻（UNIX 時間の秒）
- `X-SD-Signature`: `sha256=` と、「時刻 + `.` + 本文」を署名の秘密で HMAC-SHA256 した 16 進数

#### 8. IT 資産につなぐ
IT 資産の「名前」がホスト名か、ホスト名の最初の部分（`web01.example.co.jp` の `web01`）と同じとき、または「場所・IP アドレス」に IP アドレスかホスト名が 1 語として書いてあるとき、その資産をチケットにつなぎます。

#### 前からの共有のキー
1.0.9 までの 1 つのキー（設定の「共有のキー」）は、メールの受け口 `/support/intake/mail` に使います。前から使っているサイトでは、アラートも今までどおり受けます（復旧などの新しい動きはしません）。**共有のキーではアラートを受けない** で止められます。新しくセットアップしたサイトでは、はじめから受けません。

Postfix のパイプなど、元のメールをそのまま送れる仕組みからは `/support/intake/mail` に POST できます（共有のキー）。

### 監視の道具から IT 資産を取り込む（Exment 7.3 のデータ同期）

**1.1.0 から / Since 1.1.0**: Exment 7.3 の「データ同期」があれば、**Mackerel** と **Zabbix** のホストを IT 資産に取り込めます（7.2 では出てきません）。データ同期の画面で、接続（Mackerel は API キー、Zabbix は URL と API トークン。どちらも読むだけの権限で足ります）と、同期の設定（IT 資産のテーブルへ）を作ります。

- ホストは、すでにある IT 資産に **つなぐだけ** が初めの設定です。探す順は、前につないだ資産 → シリアル番号 → 管理番号 → 名前（FQDN か、その最初の部分）→ IP アドレス。2 つ以上あてはまるときは、つながずに同期の結果に書きます（人が直します）。
- 「新しい IT 資産を作る」にすると、あてはまる資産がないホストの資産を作ります。お客様は「グループ=お客様コード」の表で決められます（Zabbix はホストグループ、Mackerel はサービス）。
- 書くのは道具が知っていること（ホスト名・IP アドレス・OS・機種・シリアル・同期の状態など）だけです。お客様・使う人・メモなど、人が書く項目は変えません。
- 道具から消えたホスト（Zabbix で無効、Mackerel で退役も）の資産は、消さずに「同期の状態：引退」の印をつけます。

## 安全のための決まり

- **パスワードをメールで送らない**。お客様のリンクは推測できない長い番号で、**データベースにはハッシュだけ**を保存します（メールに同じリンクを入れるため、アプリの鍵で暗号化した写しも持ちます。データベースだけが漏れてもリンクは開けません）。
- リンクで見えるのは**そのチケット 1 件だけ**。社内メモ・ほかのお客様・担当者のメールアドレスは出ません。期限切れ・取り消し・まちがいは同じ「見つかりません」になります。
- 確認のコードは 10 分・5 回まで・1 回きり。リンク・フォームは IP ごとに回数を制限。CSRF・`noindex`・`X-Frame-Options: DENY`。
- 「自分の依頼内容を確認する」は、登録があってもなくても同じ表示（だれがお客様かを調べられないように）。
- 件名にチケット番号を書いても、**依頼した人・CC・同じ会社の人**でなければ、そのチケットには入りません（新しいチケットになります）。SPF・DKIM・DMARC が失敗したメールは「なりすましの疑い」で、お客様に見せない状態で受け付けます。
- 自動返信・バウンス・自分のアドレスからのメールは取り込みません（メールのループを防ぐ）。
- 満足度のリンクは、開いただけでは保存しません（メールのリンクを自動で開くセキュリティ製品が勝手に評価しないように）。
- チケットの「件名」「内容」と、やりとりの「本文」は、暗号化して保存しないでください。担当者の画面・知らせで伏せ字になり、対応できなくなります。お客様本人のページとメールには、そのままの値が出ます。
- パスワードらしき文字がチケットにあると、担当者の画面に注意を出します。

### ログインなしのページについて

Exment は、プラグインの `config.json` からはログインなしのページを作れないようにしています（安全のため）。このプラグインは、ヘルプデスクにはアカウントのないお客様の入口が必要なので、Exment が起動するときに `/support/...` のページを自分で登録します（`PublicRoutes.php`）。Exment の公開フォーム（`/publicform`）と同じ考え方で、URL の秘密が開けるものだけを見せます。

## AI について（有料・別の仕組み）

分類・返信の下書き・過去の事例の検索・電話の AI 応対は、このプラグインには入れず、**有料の別の仕組み**にする予定です。このプラグインは **AI がなくてもすべての機能が動きます**。

## 今後

- 返信の承認（新人の返事を先輩が確認してから送る）
- LINE・Teams・Slack からの受付と通知
- ベトナム語の画面、英語のメール
- AI（有料）: 分類・下書き・類似チケット・電話応対

---

<a id="english"></a>

## What this is

Exment Support Desk: one Exment plugin for IT support and the inquiry desk. Renamed in 1.1.0 from ExmentITSupport: the internal name, URL, table names (`its_` → `sd_`) and uuid are new, so it is another plugin than the versions of the old name (no data is carried over from them). Requests from customers (mail, a public form, phone) and problems found by monitoring are managed as tickets, and **the progress is shared with the customer, with or without login**.

- Exment 7.0 or later (PHP 8.2). No extra PHP extension: the IMAP client and the MIME parser are part of the plugin.
- No dependency on a particular cloud: IMAP for mail, Exment's own file storage for attachments.

**Features**: a dedicated three-pane agent desk (queues, ticket list, conversation and properties) that switches tickets without reloading, with keyboard shortcuts, drafts and dark mode; mail intake (IMAP, Japanese encodings, attachments, threading by ticket number and Message-ID, quoted text stripped), public request form with FAQ suggestions, phone intake, monitor / error-log intake with de-duplication, asset expiry tickets; replies by mail, internal notes, canned replies, knowledge suggestions, "someone else is replying" warning; secret no-login links (one ticket per link, hashed, expiring, revocable, logged) with optional one-time codes, a "my requests" link by mail, and a logged-in customer portal; SLA per customer and priority counted in business hours and Japanese holidays, paused while waiting for the customer; auto assignment, reminders, auto resolve/close, satisfaction survey; reports including work time per customer against the contract; partial-match search with AND/OR tags. Every table is an ordinary Exment custom table, so fields, views, workflows and the API are all customisable without code.

**Install**: upload the zip in **Admin settings → Plugins**, open **サポートデスク → チケット** (Tickets; **サポートデスク** on an Exment without the menu groups) and press **セットアップする**, then fill in the mailbox in **設定**. Agents go in the role group **サポートデスク 担当者**, logged-in customers in **サポートデスク お客様**. Customers use `https://your-exment/support`. The left menu has one entry, **チケット** (Tickets) in the group **サポートデスク**, which opens the desk (at the top as **サポートデスク** on an Exment without the menu groups); the tables are opened from the desk's top bar and from **設定** (1.0.7 folds the folder of 1.0.6 into that one entry the first time the desk is opened, keeping any menu an administrator added). The automation runs every five minutes through Exment's scheduler.

**Feature management** (Exment versions that have it): Support Desk adds two features, *desk* and *customer portal* (the portal needs the desk). Every feature starts off. Turning the desk off stops the desk, the portal and the batch, and its menu entry, but the tables (tickets and so on) stay as data and can still be opened as ordinary Exment tables (by URL such as `/admin/data/sd_ticket`, from the custom table list, or from a menu an administrator adds); to hide them, remove the table permissions in the role groups.

**Monitoring tools** (since 1.1.0): `/support/intake/alert` reads what Zabbix (the media type in `support-desk/tools/zabbix/`), Mackerel, Prometheus Alertmanager and Azure Monitor (common alert schema) send, as well as the generic JSON. Each sender has its own key (shown once, kept as a hash, turned off or deleted alone), sent as `X-SD-Key`, a bearer token, the password of basic auth or `?key=`, and may be limited to its addresses and, for the generic JSON and Zabbix, an HMAC-SHA256 signature (`X-SD-Timestamp`, `X-SD-Signature: sha256=hex(hmac(secret, timestamp + "." + body))`). A new sender is off until an administrator turns it on. A recovery writes "recovered" on the ticket of the same problem and, if the sender is set so, resolves or closes it; a problem back within the sender's minutes after its ticket ended opens the same ticket again (flapping); the IT asset is found by host name or IP address. The old shared key keeps working for `/support/intake/mail` and, on sites that had it, for alerts as before. `php support-desk/tools/test-alert-intake.php` checks the tools' sample bodies.

**Encrypted columns** (Exment 7.3.0 or later): do not encrypt the subject and the description of the tickets, nor the body of the messages. The agents would see them masked and could not answer. The customer's own page and mails show the real values.

**No-login pages**: Exment does not let a plugin's `config.json` open a route without login, on purpose. A help desk needs a door for people without an account, so this plugin registers `/support/...` itself while Exment boots (`PublicRoutes.php`), the same idea as Exment's public form: the secret in the URL opens one thing and nothing else.

**AI** (classification, reply drafts, similar tickets, phone agent) is planned as a separate paid service; everything here works without it.

## Product pages and management (since 1.4.0)

Off at first: turn on "Support Desk: product pages and management" and update the tables in the setup. Public pages take product questions, quote requests (a PDF right after a code by email when every product has a price) and trial keys (after a code by email, once for a company and a product, for one month). No document opens without a code sent to the address of the customer; a download link works for 5 minutes, only in the browser the code was entered in. Agents get lists of questions, quotes (order sheet, delivery note, invoice), license keys and maintenance contracts (with a CSV import). Set `EXMENT_DOCUMENT_FONT_FILE_JA` so that the PDFs carry a Japanese font. How a key is made is not part of this plugin: another plugin binds `exment_support_desk.trial_key_issuer`.

## Website chat behind a proxy

The chat window limits new chats per client IP and per box (the box's 「チャット：1 つの IP から 1 時間に始められる数」, default 5, and 「チャット：この受付箱で 1 時間に始められる数（全体）」, default 60).
The IP is Laravel's `request()->ip()`, which follows the site's trusted proxies (Exment's TrustProxies, `ADMIN_TRUST_PROXY_IPS` in .env); a raw `X-Forwarded-For` is never read. Behind a load balancer (Exment SaaS: AWS ALB) set the trusted proxies to the balancer, or every customer has the balancer's IP and the per-IP limit becomes one for the whole site; the per-box limit bounds a burst either way.

## プロキシのうしろの Web サイトのチャット

チャットの窓は、新しいチャットを IP ごとと受付箱ごとに数えて止めます（受付箱の「チャット：1 つの IP から 1 時間に始められる数」初めは 5、「チャット：この受付箱で 1 時間に始められる数（全体）」初めは 60）。
IP は Laravel の `request()->ip()` で、サイトの信頼するプロキシ（Exment の TrustProxies、.env の `ADMIN_TRUST_PROXY_IPS`）にしたがいます。`X-Forwarded-For` をそのまま読むことはしません。ロードバランサーのうしろ（Exment SaaS は AWS ALB）では、信頼するプロキシにロードバランサーを入れてください。入れないと、お客様がみなロードバランサーの IP になり、IP ごとの数がサイト全体のものになります。受付箱ごとの数は、どちらでも上限になります。
