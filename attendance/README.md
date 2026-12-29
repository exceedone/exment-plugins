# Exment Plugin Attendance（勤怠）

**[日本語](#japanese)** | **[English](#english)**

---

<a id="japanese"></a>

## これは何か

人事パックといっしょに使う、社員の勤務表のアプリです。打刻、1 か月の勤務表の入力、締めの申請と承認、会社の休みの設定ができます。データは Exment のふつうのテーブルです。

| フォルダ | プラグイン |
|---|---|
| [`ExmentAttendance/`](ExmentAttendance/) | Exment Plugin Attendance（勤怠） — 内部名 `ExmentAttendance`・URL `/admin/plugins/exment_attendance` |

- 動く Exment：7.3.0 以上（PHP 8.2 以上）。config.json の `exment_requires` にも書いてあります。
- 左メニューの「人事・総務」のグループに「勤務表」を置きます（グループが無いか、一部の役割グループにだけ見えるグループなら、一番上）。管理者が消したメニューは、作り直しません。

## できること

| 画面 | だれ | できること |
|---|---|---|
| 自分の勤務表 | 社員 | 1 か月の勤務表を入れて保存し、締めごとに申請する |
| スマホの打刻（`/mobile`） | 社員 | 出勤・退勤のボタンだけの画面。今月の集計も出る |
| 勤務表の確認と承認（`/approve`） | 承認する人 | 締めごとの一覧（1 ページ 100 人。部署と状態でしぼれる）を見て、まとめて承認する。理由を付けて差し戻す |
| 打刻の場所（`/places`） | 全社の承認する人 | 本社などの場所と範囲を登録する |
| 会社の休み（`/holidays`） | 全社の承認する人 | 毎週の休み・決まった日の休みを、会社と部署ごとに決める |
| 設定（`/settings`） | 全社の承認する人 | 承認する人・締めの単位・時間の数え方を決める |

承認する人は 2 種類です。

| | 見える人・承認できる人 | 決め方 |
|---|---|---|
| 全社の承認する人 | 全員 | システム管理者、「設定」で「全社」に入れた人、テーブル「勤怠（締め）」に「すべてのデータの編集」の権限がある人 |
| 部署の承認する人 | その部署と下の部署の人（兼務の人は、主な部署で決まる） | 「設定」で部署に入れた人。テーブルの権限は要りません |

自分の分は、自分では承認・差し戻しできません（システム管理者が「設定」で許すこともできます。ほかの人は、許すかどうかを変えられません。許したときは一覧に「自分で承認」と出ます）。社員が見られるのは自分の勤務表だけです。

部署を動いた人は、動く前の月の勤務表も、今の部署の承認する人が見て、承認します。前の部署の承認する人には見えなくなります。

### 勤務表

- 区分：出勤・休み・有給・欠勤・休日出勤・振替休日・代休。休みの日と祝日は「休み」で始まります。
- 出勤・退勤・休憩・休憩のうち深夜・中抜け・中抜けの深夜・備考を入れます。
- 日を跨ぐ勤務は「退勤は翌日」にチェックします（48 時間まで。16 時間をこえると注意が出ます）。
- 休み関連の区分（休み・有給・欠勤・振替休日・代休）を選ぶと、その行の時間を消します。少しだけ働いた日のために、時間はそのあとも入れられます。入れた時間は実働に足し、出勤日数には数えません。
- 時刻の欄は Delete・Backspace 1 回で消せます。
- 保存のときに計算します。
  - 実働：退勤 − 出勤 − 休憩 − 中抜け
  - 時間外：8 時間をこえた分
  - 深夜：22〜5 時。休憩のうち深夜の分と、中抜けの深夜の分を引きます
  - 休日：休日出勤の日と、休みの日に跨いだ分。0 時で分けます
- 休憩が空の日は、法律の決まり（6 時間まで 0、8 時間まで 45 分、こえたら 1 時間）で入れます。自動で入れた休憩は薄い字で出て、時刻を直すと計算し直します。
- 0 時をまたぐ日の休憩と中抜けは、0 時の前と後の長さの割合で分けます。
- 週 40 時間をこえた分・遅刻・早退は計算していません。給与の計算にそのまま使わないでください。
- 月の集計：出勤日数・実働・時間外・深夜・休日、有給・振替休日・代休の日数。

### 打刻

- 打刻した時刻と IP、スマホの位置（緯度・経度・誤差）を残します。その日の出勤・退勤が空なら、そこにも入れます。
- 位置は住所に直し、登録した場所の範囲の中か外かを記録します。住所に直すために、**緯度と経度を国土地理院のサービス（逆ジオコーダー、`mreversegeocoder.gsi.go.jp`）へ送ります**。送るのは緯度と経度だけで、だれの打刻かは送りません。3 秒で返事がないときや、外へ出られないサーバーでは、住所が空のまま打刻します。位置を取れないときは「位置なし」です（範囲外には数えません）。
- 0 時をすぎた退勤は、前の日の終わっていない勤務の退勤になります（「退勤は翌日」が付きます）。出勤から 16 時間（「設定」で変えられます）をこえたら、退勤の押し忘れと見て、今日の「出勤」を出し、前の日の退勤が空だと知らせます。
- 退勤を押し直すと、退勤の時刻も新しい打刻になります。手で直した退勤の時刻は変わりません。

### 締めの申請と承認

- 締めの単位は「半月（1〜15 日・16 日〜末日）」か「1 か月」です。「設定」で、会社全体に 1 つ選びます（初めは半月）。変えると、まだだれも申請していない月から変わります。前の月の区切りと状態は変わりません。
- 申請できるのは、来月の分までです。それより先の月は、入れて保存することだけできます。
- 申請した期間は直せません。何も入っていない平日があるときは、申請の前に確かめます。
- 申請中と承認ずみの日は、データの画面・取り込み・API・履歴・ごみ箱からも直せません（管理者も）。「勤怠（締め）」の状態は、このアプリの申請・承認・差し戻しだけで変わります。直すときは、差し戻す → 本人が直す → 申請 → 承認、の順です。ほかの人の日は、「すべてのデータの編集」の権限がある人だけが、データの画面・取り込み・API から変えられます。プラグインそのものを無効にしている間と、データベースに直接書く処理は、止められません。
- 承認ずみも差し戻せます。差し戻された期間は本人がまた直せ、理由が勤務表の上に出ます。
- 一覧の「開く」で、その人の勤務表を読むだけで開けます。

### 時間の数え方

どれを選ぶかは、会社の就業規則で変わります。「設定」で選びます。ほかの月と、申請中・承認ずみの日の時間は、そのままです。まだ申請していない月は、その月の勤務表を保存すると、前に入れた日も新しい数え方になります。

| | 初めの値 | ほかの選び方 |
|---|---|---|
| 休憩が空の日 | 法律の決まりの時間を引く | 引かずに「休憩が空です」と出す |
| 「休日」に数える日 | 休みの日の勤務は全部 | 選んだ曜日（法定の休日）だけ。ほかの休みの日はふつうの日と同じで、8 時間をこえた分が時間外 |
| 0 時をまたぐ勤務 | 0 時で分けて、それぞれの日で数える | 始めた日の勤務として、終わりまで数える |

### 会社の休み

- 毎週の休み（会社のシフト）：初めは土日です。
- 部署ごとのシフト：部署に無ければ親の部署、それも無ければ会社のシフトを使います。
- 兼務の人の主な部署：2 つ以上の部署に入っている人は、選んだ主な部署（と親の部署）でシフトと休みが決まります。選んでいなければ先に作った部署です。
- 決まった日の休み：年末年始などを全社か部署ごとに登録します（続けて 31 日まで）。部署では、休みの日を「出勤日」にもできます。
- 日本の祝日は自動で入ります。

## 使いはじめる

1. プラグインを入れ、管理者が **管理者設定 → 機能の管理** で「勤務表」を「使う」にします（はじめはオフで、オフの間は画面もメニューも出ません）。
2. 左メニューの「勤務表」を開いて「テーブルを作る」を押します。新しい版を入れたときも、同じボタンで足りない項目を足します。
3. 社員にプラグインのページを使う権限を付けます。
4. 「設定」で、承認する人を部署ごとか「全社」に入れます。承認する人にも、プラグインのページを使う権限が要ります。

前の試しの版から上げるとき：

- 更新すると「機能の管理」の「勤務表」はオフで始まるので、画面もメニューも消えます。データは残っています。「使う」にすると、前のデータの続きから使えます。
- 1 つの締めに行が 2 つある人は、「差し戻し」と出ても直せないことがあります。本人がもう一度申請し、承認する人が差し戻すと、直せるようになります。

## まだないもの

承認・差し戻しの通知、所定時間の設定、週 40 時間をこえた分、休暇申請の反映、PDF、ドイツ語・スペイン語・韓国語・ベトナム語・中国語の言葉を母語の人に見てもらうこと。

## 確かめていない所

- 本物のスマホから送った位置
- 国土地理院のサービスの本物の返事と、外へ出られないサーバーでの打刻

## 試す

```
php attendance/tools/test-calc.php   # 時間の計算・期間・休みの日（Exment なし）
php attendance/tools/test-rows.php   # 打刻・保存・申請・承認・だれが見られるか（メモリーの中のテーブルで。Exment なし）
php attendance/tools/test-names.php  # テーブル・列・選択肢の名前（7 言語）と、更新で名前を変えないこと
```

---

<a id="english"></a>

## What it is

A timesheet app for staff, used with the HR pack: clocking in and out, a timesheet of a month, applying for and approving the closing periods, and the days off of the company. The data are ordinary Exment tables. Requires Exment 7.3.0 or later (PHP 8.2 or later). Off at first: turn on "Timesheets" in **Feature management**, open "Timesheet" in the left menu and press the button that makes the tables.

- **Timesheet**: kinds (work, off, paid leave, absence, holiday work, substitute holiday, compensatory day off), start, end, break, night break, time away, its night part and a note. A shift past midnight is marked "ends the next day" (up to 48 hours). Choosing a kind of day off clears the times of the row; times can still be entered for a little work that day. Hours worked, overtime (over 8 hours), night (22:00–5:00) and holiday hours are worked out on saving. A break left empty is worked out too (shown in grey, and again when the times change). Hours over 40 a week, lateness and leaving early are not worked out: do not use the hours for pay as they are.
- **Clocking**: a page for phones with two buttons. The time, IP and position are kept; the position is turned into an address and checked against the registered places. For the address, **the latitude and longitude are sent to a service of the Geospatial Information Authority of Japan** (its reverse geocoder, `mreversegeocoder.gsi.go.jp`), and nothing about the person. With no answer in 3 seconds, or on a server that cannot reach the internet, the punch is kept without an address; a punch without a position is "no location", not outside. Clocking out again moves the end, unless it was corrected by hand. Over 16 hours after its start (a setting) a shift without an end counts as forgotten, and the next day begins anew.
- **Approval**: the closing unit is a half month or a month, one for the whole company; a change counts from the first month nobody has applied for. Up to the next month can be applied for. An approver approves the periods on a list (100 people a page, by department and state) and returns one with a reason. An approver of a department sees the people of it and of the departments below it; an approver of the whole company (a system administrator, one chosen in the settings, or one with "edit all" on the closing table) sees everyone. Nobody approves their own, unless a system administrator allows it in the settings. The timesheets of a person who changed departments are seen and approved by the approvers of the department of now, those of the months before too. The days of a period applied for can no longer be changed, on the data screens, by an import or by the API neither, administrators included: return the period first. From those screens, the day of somebody else is changed only by a person who may edit all the data. This holds while the app is off in Feature management too, but not while the plugin itself is disabled, nor for a query of your own on the database.
- **Settings**: the approvers, the closing unit, and how the hours are counted: whether the statutory break is taken off when none is entered, which days off count as holiday hours, and whether a shift is split at 0:00. Which is right depends on your rules of employment. In a month not applied for yet, saving the timesheet works out the days entered before in the new way too.
- **Days off**: the weekly days off of the company and of each department, the main department of a person in several, fixed days off for the company or a department (or work days for a department), and the national holidays of Japan.

Each person sees only their own timesheet.

Coming from an earlier trial version: after the update "Timesheets" is off in Feature management, so the pages and the menu entry are gone until you turn it on; the data are kept. When a period has two rows, it can say "returned" and still not be editable. Apply once more and have it returned; it can be edited then.

Not yet: notifications of approval, settings of the working hours, leave, PDF, a check of the German, Spanish, Korean, Vietnamese and Chinese words by native speakers.

Not tested: a position sent from a real phone, the answers of the real address service, and clocking on a server that cannot reach the internet.

```
php attendance/tools/test-calc.php
php attendance/tools/test-rows.php
php attendance/tools/test-names.php
```
