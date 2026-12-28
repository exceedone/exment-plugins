# Exment Plugin Attendance（勤怠）

**[日本語](#japanese)** | **[English](#english)**

---

<a id="japanese"></a>

## これは何か

人事パックといっしょに使う、社員の勤務表のアプリです。打刻、1 か月の勤務表の入力、締めの申請と承認、会社の休みの設定ができます。データは Exment のふつうのテーブルです。

| フォルダ | プラグイン |
|---|---|
| [`ExmentAttendance/`](ExmentAttendance/) | Exment Plugin Attendance（勤怠） — 内部名 `ExmentAttendance`・URL `/admin/plugins/exment_attendance` |

- 動く Exment：7.3.0 以上（PHP 8.2）。config.json の `exment_requires` にも書いてあります。
- 左メニューの「人事・総務」のグループに「勤務表」を置きます（グループが無ければ一番上）。

## できること

| 画面 | だれ | できること |
|---|---|---|
| 自分の勤務表 | 社員 | 1 か月の勤務表を入れて保存し、締めごとに申請する |
| スマホの打刻（`/mobile`） | 社員 | 出勤・退勤のボタンだけの画面。今月の集計も出る |
| 勤務表の確認と承認（`/approve`） | 承認する人 | 締めごとの一覧を見て、まとめて承認する。理由を付けて差し戻す |
| 打刻の場所（`/places`） | 承認する人 | 本社などの場所と範囲を登録する |
| 会社の休み（`/holidays`） | 承認する人 | 毎週の休み・決まった日の休みを、会社と部署ごとに決める |

承認する人は、システム管理者か、テーブル「勤怠（締め）」に「すべてのデータの編集」の権限がある人です。社員が見られるのは自分の勤務表だけです。

### 勤務表

- 区分：出勤・休み・有給・欠勤・休日出勤・振替休日・代休。休みの日と祝日は「休み」で始まります。
- 出勤・退勤・休憩・休憩のうち深夜・中抜け・備考を入れます。
- 日を跨ぐ勤務は「退勤は翌日」にチェックします（48 時間まで。16 時間をこえると注意が出ます）。
- 休み関連の区分（休み・有給・欠勤・振替休日・代休）を選ぶと、その行の時間を消します。少しだけ働いた日のために、時間はそのあとも入れられます。入れた時間は実働に足し、出勤日数には数えません。
- 時刻の欄は Delete・Backspace 1 回で消せます。
- 保存のときに計算します。
  - 実働：退勤 − 出勤 − 休憩 − 中抜け
  - 時間外：8 時間をこえた分
  - 深夜：22〜5 時。休憩のうち深夜の分を引きます
  - 休日：休日出勤の日と、休みの日に跨いだ分。0 時で分けます
- 休憩が空の日は、法律の決まり（6 時間まで 0、8 時間まで 45 分、こえたら 1 時間）で入れます。
- 月の集計：出勤日数・実働・時間外・深夜・休日、有給・振替休日・代休の日数。

### 打刻

- 打刻した時刻と IP、スマホの位置（緯度・経度・誤差）を残します。その日の出勤・退勤が空なら、そこにも入れます。
- 位置は国土地理院の逆ジオコーダーで住所に直し、登録した場所の範囲の中か外かを記録します。位置を取れないときは「範囲外（位置を取れず）」です。
- 0 時をすぎた退勤は、前の日の終わっていない勤務の退勤になります（「退勤は翌日」が付きます）。

### 締めの申請と承認

- 締めの単位は「半月（1〜15 日・16 日〜末日）」か「1 か月」です。確認と承認の画面で、会社全体に 1 つ選びます（初めは半月）。
- 申請した期間は直せません（サーバーでも書き込みません）。承認ずみも差し戻せます。差し戻された期間は本人がまた直せ、理由が勤務表の上に出ます。
- 一覧の「開く」で、その人の勤務表を読むだけで開けます。
- 月の途中で単位を変えると、前半の申請・承認がその月の状態になります。切り替えは月の初めに行ってください。

### 会社の休み

- 毎週の休み（会社のシフト）：初めは土日です。
- 部署ごとのシフト：部署に無ければ親の部署、それも無ければ会社のシフトを使います。
- 兼務の人の主な部署：2 つ以上の部署に入っている人は、選んだ主な部署（と親の部署）でシフトと休みが決まります。選んでいなければ先に作った部署です。
- 決まった日の休み：年末年始などを全社か部署ごとに登録します（続けて 31 日まで）。部署では、休みの日を「出勤日」にもできます。
- 日本の祝日は自動で入ります。

## 使いはじめる

1. プラグインを入れ、管理者が勤務表のページを開いて「テーブルを作る」を押します。新しい版を入れたときも、同じボタンで足りない項目を足します。
2. 社員にプラグインのページを使う権限を付けます。
3. 承認する人に、テーブル「勤怠（締め）」の「すべてのデータの編集」の権限を付けます。

## まだないもの

承認・差し戻しの通知、所定時間の設定、休暇申請の反映、PDF、日本語・英語以外の言葉。

## 試す

```
php attendance/tools/test-calc.php   # 時間の計算・期間・休みの日（Exment なし）
```

---

<a id="english"></a>

## What it is

A timesheet app for staff, used with the HR pack: clocking in and out, a timesheet of a month, applying for and approving the closing periods, and the days off of the company. The data are ordinary Exment tables. Requires Exment 7.3.0 or later (PHP 8.2).

- **Timesheet**: kinds (work, off, paid leave, absence, holiday work, substitute holiday, compensatory day off), start, end, break, night break, time away and a note. A shift past midnight is marked "ends the next day" (up to 48 hours). Choosing a kind of day off clears the times of the row; times can still be entered for a little work that day. Hours worked, overtime (over 8 hours), night (22:00–5:00) and holiday hours are worked out on saving.
- **Clocking**: a page for phones with two buttons. The time, IP and position are kept; the position is turned into an address with the reverse geocoder of the Geospatial Information Authority of Japan and checked against the registered places.
- **Approval**: the closing unit is a half month or a month, one for the whole company. An approver (a system administrator, or one with "edit all" on the closing table) approves the periods on a list and returns one with a reason. A period applied for can no longer be changed.
- **Days off**: the weekly days off of the company and of each department, the main department of a person in several, fixed days off for the company or a department (or work days for a department), and the national holidays of Japan.

Each person sees only their own timesheet.

Not yet: notifications of approval, settings of the working hours, leave, PDF, languages other than Japanese and English.

```
php attendance/tools/test-calc.php
```
