# Exment Plugin Expense（経費精算）

**[日本語](#japanese)** | **[English](#english)**

---

<a id="japanese"></a>

## これは何か

Exment の申請パックの「経費精算」を、1 つの画面で入力・申請・承認できるようにするプラグインです。データは Exment の「経費精算」と「経費明細」のテーブルに入り、申請と承認は Exment のワークフローのままです。

| フォルダ | プラグイン |
|---|---|
| [`ExmentExpense/`](ExmentExpense/) | Exment Plugin Expense（経費精算） — 内部名 `ExmentExpense`・URL `/admin/plugins/exment_expense` |

- **Exment 8.0 以上で動きます。Exment 7 には入りません。**
- 開発中です。画面の言葉は、日本語・英語・ドイツ語・スペイン語・韓国語・ベトナム語・中国語（簡体字）です。準備で足す列と経費項目の名前は、日本語と英語です。

## 使いはじめる

1. プラグインを入れて、「機能の管理」で「経費精算」をオンにします（はじめはオフ）。
2. 同じ行の「準備」を開き、「足りないものを作る」を押します。今ある表・項目・データは変えません。
3. 使う人を、申請パックの役割グループ「申請者」「承認者」に入れます。

「準備」をすると、経費精算を見られる人は、その明細と領収書も見られるようになります。承認する人が、明細を見て承認できるようにするためです。

## 領収書の読み取り（AI-OCR）

AI がなくても、領収書を見ながら値を手で入れれば、ほかの機能は全部使えます。読み取りを使うときは、管理者が次の 3 つをします。

1. 「機能の管理」で、AI エージェント（BYO AI）と AI-OCR をオンにします。
2. AI の設定の画面で、使う AI を選びます。Claude・OpenAI・Gemini か、自分のサーバーの AI（OpenAI と同じ形の API。Ollama・vLLM・LM Studio など）です。
3. 同じ画面の AI-OCR の所で、画像を読めるモデルを選びます。自分のサーバーの AI では、モデルの名前を入れて、「画像を読む」などの印を付けておきます。

自分のサーバーの AI を使うとき：

- PDF を読めないモデルが多くあります。そのときは、カメラで撮るか、画像で入れます。PDF も領収書として付けられます。値は手で入れます。
- 1 枚に数分かかることがあります。画面は最大で 5 分ほど待ちます。もっと長くするときは、サーバーの `EXMENT_AI_AGENT_TIMEOUT`（秒）を大きくします。
- Web サーバーが先に待つのをやめても、読み取りは続き、画面は答えを受け取ります。Web サーバーが PHP そのものを止める設定（IIS の FastCGI の時間切れなど）のときは、その時間も長くしてください。
- 読めた欄だけが入ります。残りは手で入れます。

AI に閉じている表は、AI に渡しません。「経費明細」と「経費項目」の表も AI に開くと、AI-OCR が使えます。表が閉じているときは、「準備」の画面にその名前が出ます。

3.5 MB より大きい写真は、画面が小さくしてから AI に送ります。明細に付く領収書は、選んだファイルのままです。

## 標準の画面から使うとき

- 明細を標準の画面・API・取り込みで直しても、「合計」は計算し直されます。一覧と月の合計にも出ます。
- 番号（経費項目）のない明細があると、標準の画面からも申請できません。プラグインを入れる前に作った下書きも同じです。「経費の入力・集計」で開いて保存すると、内容の言葉から番号が入ります。入らないときは、番号を選びます。
- 標準の画面で承認するときは、開き直してから承認してください。画面を開いたあとに中身が変わっていても、標準の画面は知らせません。「経費の入力・集計」の画面では、知らせて止まります。

## 準備が欠けたとき

足した列を消したり、経費項目を全部消したりすると、このプラグインの画面は使えなくなります。管理者が開くと「準備」の画面が出て、足りない物が分かります。

そのあいだも、次の決まりは働いています。

- 自分の経費精算は、自分では承認できない。
- 申請した人が分からない経費精算は、承認できない。
- 申請中・承認済みの経費精算に、明細を足せない。明細も領収書も変えられない。

標準の画面で止まったときも、準備に足りないものがある事を出します。

申請は止まりません。申請の前の確かめは、行の数・日付・金額だけになります。

「機能の管理」でオフにすると、このプラグインの画面は閉じます。「準備」を一度でも終えていれば、上の決まりはそのまま働きます。申請の前の確かめはしません。

「準備」が Exment の申請パックもオンにしたときは、オフにすると申請パックもオフになり、「未処理の申請」と申請パックのテーブルがメニューから消えます。もう一度オンにすると、元のメニューに戻ります。テーブル・データ・役割グループは残ります。前から申請パックを使っていたサイトと、稟議・出張申請・支払い申請・休暇申請のどれかにデータがあるサイトでは、申請パックは変わりません。経費精算を Exment の標準の画面だけで続けるときは、「機能の管理」で申請パックをオンにしてください。

決まりも止めて Exment の標準の動きにもどすときは、プラグインの管理の画面で、このプラグインを無効にします。「準備」の前で、機能もオフのあいだは、何も働きません。

## Exment の「経費」の画面との使い分け

同じデータを、2 つの画面で見られます。

| 画面 | 使うとき |
|---|---|
| メニューの「経費の入力・集計」（このプラグイン） | 経費を入力する、領収書を読み取る、申請する、承認する、集計や Excel を見る |
| Exment の「経費精算」「経費明細」のデータの画面 | 項目を足す、検索や一括の出力など、Exment の標準の機能を使う |

ふだんは「経費の入力・集計」だけで足ります。標準の画面で入れた明細には番号・科目が入らないので、申請の前に、このプラグインの画面で選びます。

## Excel の仕分け

Excel の様式の右の方には、経費項目の番号ごとに金額を分ける列があります（はじめは隠れています）。番号 1〜21 と 99 の列です。

どの列にも入らない明細があると、合計の右に「仕分け外 1行 5,000円」のように赤い字で出ます。会社で番号を足したときは、様式の列も足してください。番号をふり直したときは、別の列に入っても、この字は出ません。様式の番号も直してください。

## ゴミ箱

経費精算を消すと、明細もいっしょにゴミ箱に入ります。もどすと、いっしょに消えた明細だけがもどります。先に消してあった明細は、ゴミ箱に残ります。

経費精算を消す 3 秒前までに消した明細は、消えた時刻が、最大で 3 秒ほど前になります。いっしょに消えた明細と見分けるためです。

## プラグインを消したあとに残る物

入れ直したときは、「準備」の「足りないものを作る」をもう 1 回押してください。押すまで、管理者でない人は画面を開けません。前のデータと領収書は、そのまま見られます。

経費精算のデータと領収書は、残ります。次の物も残ります。いらなければ、管理者が Exment の画面で消してください。

- メニューの「経費の入力・集計」。もう一度入れると、同じ場所のまま使えます。
- 「経費項目」のテーブルと、「経費精算」「経費明細」に足した列。列を消すと、中の値も消えます。
- 役割グループ「経費の閲覧（社労士・税理士）」。
- 経費精算を見られる人に明細も見せる設定（経費明細のテーブルの設定）。

「自分の経費精算は承認できない」などの決まりは、プラグインを消すと止まります。

## Unreleased

- 最初の版。

## テスト

```
php expense/tools/test-guards.php   # 準備が欠けても決まりが働くこと（Exment なし）
php expense/tools/test-trash.php    # 経費精算といっしょにもどる明細（Exment なし）
php expense/tools/test-ocr.php C:/exment   # 3 つの提供元のにせの答えが、欄に入るまで（Exment 8.0 のソースのフォルダを渡す）
```

---

<a id="english"></a>

## What it is

Screens to enter, submit and approve the expense claims of Exment's request pack in one place. The data stays in the tables "Expense claims" and their lines, and submitting and approving stay Exment's workflow.

| Folder | Plugin |
|---|---|
| [`ExmentExpense/`](ExmentExpense/) | Exment Plugin Expense — plugin name `ExmentExpense`, URL `/admin/plugins/exment_expense` |

- **Needs Exment 8.0 or later. It cannot be installed in Exment 7.**
- In development. The screens are in Japanese, English, German, Spanish, Korean, Vietnamese and Chinese (simplified). The names of the columns and of the expense items that the setup adds are in Japanese and English.

## Getting started

1. Install the plugin and turn on "Expense claims" in Feature management (off at first).
2. Open "Setup" on the same row and press "Make what is missing". The tables, columns and data that are there stay as they are.
3. Put the people in the role groups "Applicants" and "Approvers" of the request pack.

After the setup, whoever may see a claim also sees its lines and receipts, so that the approvers see what they approve.

## Reading receipts (AI-OCR)

Without an AI the values are entered by hand beside the receipt, and everything else works. To have receipts read, an administrator does three things:

1. Turn on the AI agents (BYO AI) and AI-OCR in Feature management.
2. On the page of the AI settings choose the AI: Claude, OpenAI or Gemini, or an AI on a server of your own (an API of the same form as OpenAI: Ollama, vLLM, LM Studio and others).
3. On the same page, under AI-OCR, choose a model that reads pictures. For an AI on your own server, enter the names of its models and tick what each can do.

With an AI on your own server:

- Many models do not read PDFs. Take a photo or give a picture then. A PDF can still be the receipt of a line, with the values entered by hand.
- One receipt may take a few minutes. The screen waits up to about 5 minutes. For longer, raise `EXMENT_AI_AGENT_TIMEOUT` (seconds) on the server.
- When the web server stops waiting first, the reading goes on and the screen still gets the answer. Where the web server stops PHP itself (the FastCGI timeouts of IIS, for example), raise that time too.
- Only the fields that were read are filled in. The rest is entered by hand.

A table that is closed to AI is not given to it. Open the tables of the expense lines and of the expense items to AI as well, and AI-OCR can be used. While one of them is closed, the setup page names it.

A photo over 3.5 MB is made smaller before it goes to the AI. The receipt of the line stays the file that was chosen.

## Using the standard pages of Exment

- When a line is changed on its standard page, by the API or by an import, the total of its claim is worked out again. The list and the totals by month show it.
- A claim with a line without an item number cannot be submitted from the standard pages either, nor can a draft from before the plugin. Open it in "Enter and total expenses" and save it: the number comes from the words of the content. Where none fits, choose it.
- Before you approve on a standard page, open the page again. It does not tell you that the claim has changed since you opened it. The page of the plugin does, and stops.

## When a part of the setup is missing

When a column of the plugin or all the expense items are deleted, its screens cannot be used. An administrator who opens them comes to "Setup", which says what is missing.

These rules stay on meanwhile:

- Nobody approves a claim of their own.
- A claim whose applicant is not known cannot be approved.
- No line can be added to a submitted or approved claim, and its lines and receipts cannot be changed.

When a standard page is stopped by one of them, it also says that a part of the setup is missing.

Claims can still be submitted. Only the number of lines, the dates and the amounts are checked before that.

Turned off in Feature management, the screens of the plugin are closed. Once the setup has been done, the rules above stay on; nothing is checked before a claim is submitted.

When it was the setup that turned on the request pack of Exment, the pack goes off with the plugin's feature, and the pending requests and the tables of the pack leave the menu. Turned on again, they are back in the menu as they were. The tables, the data and the role groups stay. Nothing of the pack changes on a site that used it before, or that has data in its approval requests, trips, payments or leave. To go on with the claims on the standard pages of Exment alone, turn on the request pack in Feature management.

To stop the rules too and have Exment as it is without the plugin, make the plugin itself inactive on the plugin page. Before the setup, while the feature is off, nothing of the plugin is at work.

## This plugin and the standard pages of Exment

The same data can be seen in two places.

| Page | Used to |
|---|---|
| "Enter and total expenses" in the menu (this plugin) | enter expenses, read receipts, submit, approve, look at the totals and the Excel file |
| Exment's own pages of the claims and their lines | add columns, search, export, and whatever else Exment does |

"Enter and total expenses" is enough for everyday work. A line entered on the standard page has no number and item: choose it on the screen of the plugin before submitting.

## The columns of the Excel form

On the right the Excel form has columns (hidden at first) that sort the amounts by the number of the item: 1 to 21, and 99.

When a line is in none of them, a red text beside the total says so, as 「仕分け外 1行 5,000円」 (1 line, 5,000 yen). If you add numbers, add their columns to the form. If you give the numbers to other items, a line may be in the wrong column without this text: change the numbers in the form too.

## The trash

A claim goes to the trash with its lines. When it is restored, only the lines that went with it come back. The ones deleted before stay in the trash.

A line deleted less than 3 seconds before its claim is given a time up to about 3 seconds earlier, to tell it from the ones that went with the claim.

## What stays when the plugin is deleted

After installing it again, press "Make what is missing" on the setup page once more. Until then only administrators can open the pages. The data and the receipts from before are there as they were.

The claims and the receipts stay. So do these. If you do not need them, an administrator can delete them in Exment.

- "Enter and total expenses" in the menu. Installed again, the plugin uses it where it is.
- The table of the expense items, and the columns added to the claims and their lines. A column takes its values with it.
- The role group 「経費の閲覧（社労士・税理士）」 (only looks at the claims).
- The setting that shows the lines to whoever may see their claim (on the table of the lines).

The rules, as the one that nobody approves a claim of their own, stop when the plugin is deleted.

## Unreleased

- The first version.

## Tests

```
php expense/tools/test-guards.php   # the rules stay on while a part of the setup is missing (no Exment)
php expense/tools/test-trash.php    # the lines that come back with their claim (no Exment)
php expense/tools/test-ocr.php C:/exment   # made-up answers of the 3 providers, into the fields (give the folder of the source of Exment 8.0)
```
