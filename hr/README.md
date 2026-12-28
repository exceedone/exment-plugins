# Exment Plugin HR（人事）

**[日本語](#japanese)** | **[English](#english)**

---

<a id="japanese"></a>

## これは何か

Exment 7.3 の人事パック（社員名簿・入退社の手続き・やること）の上で動く、人事のアプリです。データは Exment のふつうのテーブルのままです。社員名簿は個人情報なので、だれに何を見せるかはアプリが決まりで決めます。

| フォルダ | プラグイン |
|---|---|
| [`ExmentHR/`](ExmentHR/) | Exment Plugin HR（人事） — 内部名 `ExmentHR`・URL `/admin/plugins/exment_hr` |

- 動く Exment: 7.3.0 以上（PHP 8.2）。config.json の `exment_requires` にも書いてあります。
- 開発中です。いまあるのは、ホーム（自分のカード・部下・名簿・自分のやること・人事の数と手続き）と社員のページです。

## 見えてよい範囲

| だれ | 見えるもの |
|---|---|
| 社員（パックの役割「社員」） | 名簿：名前・所属・役職・内線・勤務地だけ。自分と部下の個人の項目 |
| 上長（社員名簿の「上長」の列） | 部下の個人の項目（社員番号・雇用形態・入社日・状態・備考・上長）と手続き |
| 人事（パックの役割「人事・総務」、システム管理者） | 全員の個人の項目、在籍・休職・退職の数、今月の入社・退社、進行中の手続き |
| パックの役割のない人 | 何も見えません（403） |

- 名簿は、探す言葉か所属を選んだときだけ、50 人まで出します。全員の一覧・並べ替え・ページ送り・書き出しはありません。退職した人は出ません。
- 個人の項目のある社員のページを開くと、Exment の操作ログに残ります（だれがだれを見たか）。
- 出す項目は、コードの中に決めてあります（設定や URL で広げられません）。

**人事パックの権限について**：これまでの人事パックは、役割「社員」に社員名簿の「全データの閲覧」を付けていて、社員が Exment のデータの画面でほかの人の全部の項目を見られました。Exment 7.3.4 からは、名簿のテーブルを見られるのは「人事・総務」だけになる予定です。すでに人事パックを入れたサイトでは、管理者設定 → 役割グループ →「社員」で、社員名簿の「全データの閲覧」を外してください。このアプリの名簿は、それでも名前・所属・役職・内線・勤務地を見せます（アプリが決まった項目だけを読みます）。

## 使いはじめる

1. テンプレートの「人事パック」を入れ、人事の人を「人事・総務」、社員を「社員」の役割グループに入れます。
2. このプラグインを入れて、管理者設定の「機能の管理」で「人事のアプリ」をオンにします（はじめはオフ）。
3. 管理者がアプリのホームを開くと、まだ権限のないパックの役割グループと「これらの役割グループに権限を付ける」ボタンが出ます（管理者だけ）。押して確かめると、権限が付き、操作ログに残ります。
4. 上長に部下の個人の項目を見せるときは、管理者がホームの「『上長』の列を足す」を押し、人事が社員ごとに上長を入れます。上長の列は人事だけが変えられます（社員は社員名簿を編集できません）。

「暗号化して保存」（Exment 7.3.0 以降）の列は、この画面でも伏せ字（****1234）で出ます。手続きの件名・氏名は、見分けられなくなるので暗号化しないでください。

## 言葉

画面の言葉は、日本語・英語・ドイツ語・スペイン語・韓国語・ベトナム語・中国語（簡体）です。

## Unreleased

- はじめての版（ホーム・名簿・社員のページ・自分のやること・人事の数と手続き、上長の列を足すボタン、パックの役割グループへの権限のボタン、機能の管理の行、メニュー）。

## 試す

```
php hr/tools/test-privacy.php   # だれに何を見せるか・名簿の検索・やること（Exment なし）
php hr/tools/test-words.php     # 画面の言葉が 7 つの言語にそろっているか
```
`hr/tools/check-privacy-e2e.php` は、Exment の中で動かす確かめです（ファイルの頭に使い方）。

---

<a id="english"></a>

## What it is

The HR app on the HR pack of Exment 7.3 (staff list, joining and leaving procedures, tasks). The data stays in ordinary Exment tables. The staff list is personal data: who sees what is the app's own rule.

| Folder | Plugin |
|---|---|
| [`ExmentHR/`](ExmentHR/) | Exment Plugin HR — plugin name `ExmentHR`, URL `/admin/plugins/exment_hr` |

- Needs Exment 7.3.0 or later (PHP 8.2); also in `exment_requires` of config.json.
- In development: the home (your card, your reports, the directory, your tasks, the numbers and procedures for HR) and the page of an employee.

## Who sees what

| Who | Sees |
|---|---|
| Staff (the pack's role "Staff") | The directory: name, department, position, extension and place of work only. Their own personal fields and their reports' |
| A manager (the column "Manager" of the staff list) | The personal fields (employee number, employment type, join date, status, note, manager) and procedures of their reports |
| HR (the pack's role "HR & general affairs", system administrators) | Everyone's personal fields, the numbers by status, joining and leaving this month, open procedures |
| Without a role of the pack | Nothing (403) |

- The directory lists people only for a search (a word or a department), at most 50. There is no list of everyone, no sorting, no pages and no export. Retired people are left out.
- Opening the page of an employee with the personal fields is written to Exment's operation log (who saw whom).
- The fields shown are fixed in the code; no setting or URL widens them.

**The permissions of the HR pack**: the HR pack gave its role "Staff" "view all data" on the staff list, so staff could see every column of everyone on Exment's data pages. From Exment 7.3.4, only "HR & general affairs" is planned to see the table. On a site that installed the HR pack already, remove "view all data" of the staff list in Admin setting → Role groups → "Staff". The directory of this app still shows name, department, position, extension and place of work (the app reads those fixed fields only).

## Getting started

1. Install the template "HR pack". Put HR people in its role group "HR & general affairs" and staff in "Staff".
2. Install this plugin and turn on "HR app" in Admin setting → Feature management (off at first).
3. On the app's home, administrators see the role groups of the pack without the permission yet, with a button "Give these role groups the permission". After a confirmation it gives them the permission, written in the operation log.
4. To let managers see their reports' personal fields, an administrator presses "Add the column 'Manager'" on the home, and HR fills in each employee's manager. Only HR can change it (the staff cannot edit the staff list).

Encrypted columns (Exment 7.3.0 or later) are shown masked (****1234) on these screens too. Do not encrypt the titles of procedures and the names of persons: nobody could tell them apart.

## Languages

Japanese, English, German, Spanish, Korean, Vietnamese and Chinese (Simplified).

## Unreleased

- The first version (home, directory, the page of an employee, your tasks, the numbers and procedures for HR, the button that adds the manager column, the permission button for the pack's role groups, the row in Feature management, the menu).

## Tests

```
php hr/tools/test-privacy.php   # who sees what, the directory search, tasks (no Exment)
php hr/tools/test-words.php     # the words of the screens in the 7 languages
```
`hr/tools/check-privacy-e2e.php` is a check run inside an Exment (how to use it is at its top).
