# Exment Plugin SNS（SNS ツール）

**[日本語](#japanese)** | **[English](#english)**

---

<a id="japanese"></a>

## これは何か

SNS のアカウントで、お客さまにメッセージを届ける SNS ツールです。**いまは LINE 公式アカウント（Messaging API）に対応**しています。Meta（Facebook・Instagram）・X・Google は準備中で、画面には「準備中」と出ます。

アカウント・友だち・タグ・メッセージの型・シナリオ・一斉配信は Exment のふつうのテーブルなので、項目・ビュー・権限・API はそのまま使えます。

| フォルダ | プラグイン |
|---|---|
| [`ExmentSns/`](ExmentSns/) | Exment Plugin SNS — 内部名 `ExmentSns`・URL `/admin/plugins/exment_sns` |

- 動く Exment: **7.3.3 以上**（機能の管理と、秘密の暗号化を使います）
- 開発中です（0.2.0）。アカウントの一覧・友だち・タグ・メッセージの型（テキスト・画像・ボタン）・1 人への送信・タグでしぼった一斉配信・全員への配信・ステップ配信・配信の停止・送った記録・ダッシュボード。
- 0.2.0 で ExmentLine（Exment Plugin LINE 0.1.0）から名前を変えました。**新しいプラグインです**（uuid も別）。ExmentLine からの移しかえはありません：ExmentLine を入れたサイトは、ExmentLine を外し、そのテーブルを消してから入れてください（下の「ExmentLine から」）。
- Exment の社員向けの LINE 通知（システム設定の LINE）とは別のものです。**LINE のチャネルは通知用とは別にしてください**（1 つのチャネルには Webhook の URL を 1 つしか置けません）。Exment 本体の `line_flex_template`・`line_send_log` には触りません（このプラグインのテーブルはすべて `sns_` で始まります）。

## 機能は最初は止まっています

このプラグインには、機能の管理（管理者設定 → 機能の管理）の行が 3 つあり、**入れたときはすべて切れています**。切れているあいだは、その画面やアドレスは 404 になります。

| 行 | 中身 |
|---|---|
| SNS ツール（`exment_sns.app`） | プラグインの画面・毎分の処理・ダッシュボード |
| SNS へ送る（`exment_sns.send`） | SNS へのすべての送信。切ると何も送りません（予定は残り、入れると続きから送ります） |
| SNS からの受け口（`exment_sns.webhook`） | SNS が呼ぶ公開のアドレス `/exment-sns/webhook/{SNS}/{キー}`（アカウントごとに 1 つ） |

「SNS へ送る」と「SNS からの受け口」は、「SNS ツール」が入っているときだけ動きます。デモのサイト（Exment のデモモード）では、入れても送りません。

## 画面

- **アカウント**（最初の画面）：アカウントの一覧です。SNS（アイコンと名前）・アカウント名・状態・友だち／フォロワーの数・今月送った数・最後に受け取った日時。行からアカウントの画面へ進みます。下に SNS の一覧があり、準備中の SNS には「準備中」と出ます。
- **アカウントの画面**：状態・時間帯・送らない時間・接続の設定（SNS 管理者だけ）・Webhook の URL・最後に受け取った／断ったリクエスト。
- **ダッシュボード**：すべてのアカウントの合計と、アカウントごとの数（友だち・ブロック・30 日に送った数・月の残り・グラフ）。1 つのアカウントにしぼれます。Exment のダッシュボードの「プラグイン」の箱にも出せます。
- **友だち・一斉配信・送信の記録**：アカウントでしぼれます。

## 使いはじめ（LINE）

1. プラグインを入れ、機能の管理で「SNS ツール」を入れます。
2. プラグインの「セットアップ」を押します（テーブル・役割グループを作ります）。
3. LINE 側の用意（[LINE Developers](https://developers.line.biz/)）
   - LINE 公式アカウントを作り、Messaging API を使うようにします（プロバイダーとチャネルができます）。
   - チャネルの「チャネル基本設定」で **チャネル ID** と **チャネルシークレット** を確かめます。
   - 「Messaging API 設定」で、応答メッセージ・あいさつメッセージを、このプラグインで送るなら LINE 側では切ります。
4. プラグインの「アカウント」で「アカウントを足す」を押し、SNS は「LINE」のまま、名前・時間帯・送らない時間などを入れます（Messaging API のチャネル 1 つが 1 アカウントです）。アカウントの画面で **チャネル ID とチャネルシークレット** を入れて「接続を確かめる」を押します。
   - アクセストークンは、チャネル ID とシークレットから、そのつど 15 分のトークンを取ります（おすすめ）。長期のトークンを貼ることもできますが、期限がないので、もれると危険です。
   - 入れた値は暗号化して保存し、画面には「設定済み／未設定」しか出しません。ログにも出しません。
5. アカウントの画面にある **Webhook の URL**（`https://<サイト>/exment-sns/webhook/line/<24 文字のキー>`）を、LINE Developers の「Webhook URL」に入れ、「Webhook の利用」と「**Webhook の再送**」をオンにします。
6. 機能の管理で「SNS からの受け口」を入れ、LINE Developers の「検証」を押します。アカウントの画面の「SNS から最後に届いた日時」が入れば、つながっています。
   - 届かないときは、アカウントの画面の「最後に断った LINE のリクエスト」に理由が出ます（`signature_mismatch`＝シークレットちがい、`key_unknown`＝古い URL か別の SNS の URL、`feature_off`＝機能が止まっている、`rate_limited`＝正しくないリクエストが続いて 30 分待ち など）。サーバーのログにも `exment_sns webhook refused: <理由> ... provider=line account=<番号>` の 1 行が出ます（本文やヘッダーは出しません）。
7. 送るときは、機能の管理で「SNS へ送る」を入れます。

## 役割

セットアップが 3 つの役割グループを作ります（人は管理者が入れます）。

| 役割グループ | できること |
|---|---|
| SNS 管理者（`sns_admin_group`） | アカウントと接続の設定（シークレット・トークン）、ほかのすべて |
| SNS 担当（`sns_staff_group`） | 友だち・タグ・メッセージの型・シナリオ・一斉配信の下書き、テスト送信 |
| SNS 送信者（`sns_sender_group`） | 一斉配信を送る・予約する・取り消す、1 人に送る |

## 送り方

- **1 人へ**：友だちの画面から、型か文を送ります（月の通数を 1 通使います）。
- **一斉配信**：SNS 担当が「SNS 一斉配信」に下書きを作り（アカウント・タグ・除くタグ・型・日時）、**テスト送信**（友だちの「テスト送信先」をはいにした、自分の LINE あて）をしてから、SNS 送信者が送ります。テストのあとで中身を変えると、もう一度テストが要ります。送る前に人数と月の残りを出し、**足りなければ送りません**。タグでしぼると 500 人ずつに分けて送ります（LINE の multicast）。「全員」は、配信を止めた人がいなければ LINE の一斉送信（broadcast）、いれば multicast で、止めた人を除きます。日時が先なら予約になり、5 分前まで取り消せます。
- **ステップ配信**：「SNS シナリオ」（始まり：友だち追加・タグが付いた・手で／ボタンで）と、その子の「各通」（何分後／何日後の何時・送る条件のタグ・型・送ったあとのタグ）。毎分の処理が送ります。送る直前に、友だちか・配信を止めていないか・やめるタグがないか・送らない時間でないかを見直します。同じ人に同じ通は 1 回だけです。
- **あいさつ**：アカウントの「友だち追加のあいさつ」の型を、返事（無料）で送ります。
- **配信の停止**：友だちが「配信停止」（アカウントで変えられます）と送るか、ボタンの `optout` で止まり、「配信再開」で戻ります。友だちの画面からも変えられます。

**やり直し**：送信にはやり直しのキー（LINE は `X-Line-Retry-Key`）を付け、429・5xx・タイムアウトは 10 秒・30 秒・2 分・10 分あとに同じキーでやり直します。LINE が 409（受け付け済み）を返したら、送れたものとして扱います。400・403 はやり直さず、理由を記録に残します。

## SNS（provider）のしくみ

SNS ごとにちがう所は「provider」にまとめてあります（`ExmentSns/Providers/`）。ほかのもの（アカウント・友だち・タグ・型・ステップ・一斉配信・やり直し・月の通数・記録）は、どの SNS でも同じです。

- `Providers/Provider.php`：provider の約束（interface）。キー（`line`）・名前・アイコン・使えるか（準備中か）、送信（1 人・複数・全員・返事）と 1 回の上限、Webhook の署名の確かめ・本文の読み取り・イベントの処理、月の通数、接続の設定のフォーム・確かめ・接続テスト。
- `Providers/Providers.php`：provider の一覧。`line`（使える）、`meta`・`x`・`google`（準備中：一覧に「準備中」と出るだけで、送らず、受けず、通信のコードもありません）。
- `Providers/Line/`：LINE の provider（`LineProvider`）と、LINE の API（`LineApi`）・署名（`Signature`）・イベント（`LineEvents`）。
- アカウント（`sns_account`）は「SNS」の列（`provider`：line・meta・x・google、最初は line）を持ちます。友だち・一斉配信、プラグインのテーブル（秘密・Webhook のイベント・送受信・ステップの送信・日ごとの数・月の通数）にも、アカウントの SNS を写して持たせます。
- Webhook は SNS ごとに `/exment-sns/webhook/{SNS}/{キー}` です。キーは別の SNS のアドレスでは見つかりません（`key_unknown`）。準備中の SNS のアカウントは `provider_unavailable` で断ります。
- 新しい SNS を足すときは、`Providers/<名前>/` に provider を作り、`Providers::make()` の準備中の行と入れかえ、7 言語の言葉と画面の接続のフォーム（`resources/views/providers/`）を足します。

## このあと

- Meta（Facebook ページ・Instagram）・X・Google（ビジネスのメッセージ・YouTube など）の provider。
- LINE の第 2 段：リッチメニュー・Flex メッセージの作成画面・属性でしぼる配信（narrowcast）・1 対 1 のチャット画面・キーワードの自動返事・URL のクリックの計測・顧客やユーザーとのつなぎ・フォームの回答でタグ。

## 記録と個人情報

- 送った・受けたメッセージは「送信の記録」に残ります（中身の要約・状態・HTTP の番号・SNS のリクエスト ID）。
- Webhook の本文は 30 日、送った中身（やり直し用）は 180 日で消します。
- 友だちの ID・表示名・画像・やりとりは個人情報です。利用目的や規約へのリンクを、あいさつの型に入れてください。同意は「SNS 同意」に残せます。

## 秘密について

- チャネルシークレット・アクセストークンは `sns_account_secrets` に、Exment の暗号化（`Secrets`）で入れます。カスタムテーブルには入れません。画面には「設定済み／未設定」しか出しません。
- フォームの欄の名前は、Exment の操作ログがいつも伏せる名前（`system_line_channel_secret`・`access_token`）です。
- ログの行に、秘密・トークン・リクエストの本文やヘッダーは出しません（テストで確かめています）。
- `php artisan exment:app-key` で APP_KEY を変えるときは、このプラグインの秘密も移されます（`AppKeySecrets`）。

## ExmentLine から

ExmentSns は新しいプラグインで、ExmentLine 0.1.x のデータは移しません。ExmentLine を入れたサイトでは、ExmentLine を外してから ExmentSns を入れ、セットアップをやり直します。ExmentLine が作ったもの（必要なら消します）：

- カスタムテーブル：`line_channel`・`line_friend`・`line_tag`・`line_template`・`line_scenario`・`line_scenario_step`・`line_broadcast`・`line_consent`
- プラグインのテーブル：`lin_channel_secrets`・`lin_webhook_events`・`lin_messages`・`lin_enrollments`・`lin_deliveries`・`lin_postbacks`・`lin_daily_stats`・`lin_quota`
- 役割グループ：`line_admin_group`・`line_staff_group`・`line_sender_group`
- メニュー：`exment_line`、機能の管理の行：`exment_line.app`・`exment_line.send`・`exment_line.webhook`

Exment 本体の `line_flex_template`・`line_send_log` は Exment のものです。消さないでください。

「暗号化して保存」（Exment 7.3.0 以降）の列は、この画面でも伏せ字（****1234）で出ます。アカウントの名前・友だちの名前・Webhook のキーは、見分けられなくなるので暗号化しないでください。

## テスト

SNS には送りません。偽の LINE（`sns/tools/sns-test-lib.php` の `FakeLine`）とメモリーの上のストアで確かめます。

```
php sns/tools/test-sns-plugin.php    # 設定・機能の管理・7 言語・テーブル（line_ がない）・SNS の一覧・アカウントの一覧・秘密
php sns/tools/test-sns-webhook.php   # アドレスの SNS・署名・同じイベントは 1 回・順番・follow/unfollow/message/postback・断った理由
php sns/tools/test-sns-dbstore-scope.php  # ログインのない Webhook でもカスタムテーブルが読める（Exment の絞りこみの代わり）
php sns/tools/test-sns-send.php      # Retry-Key・409・やり直し・月の通数・500 人ずつ・一斉配信
php sns/tools/test-sns-steps.php     # ステップ配信（1 回だけ・送らない時間・止まる条件）
node sns/tools/test-sns-ui.js        # 画面のスクリプト
```

## 版の記録

| 版 | 中身 |
|---|---|
| 0.2.0 | ExmentLine から名前を変えました（`ExmentSns`・`exment_sns`・新しい uuid）。SNS ツールにして、SNS ごとの所を provider に分けました（いまは LINE だけ、Meta・X・Google は準備中）。最初の画面をアカウントの一覧に、ダッシュボードはアカウントの合計に。テーブルは `sns_` に（ExmentLine からの移しかえはありません） |
| 0.1.0 | ExmentLine（Exment Plugin LINE）として：友だち・タグ・メッセージの型・1 人への送信・一斉配信・ステップ配信・配信の停止・記録・ダッシュボード |

---

<a id="english"></a>

## What this is

An SNS tool: it sends messages to your customers through your SNS accounts. **Today it supports LINE Official Account (Messaging API).** Meta (Facebook, Instagram), X and Google are coming soon and are shown as "Coming soon" on the screens.

Accounts, friends, tags, message templates, scenarios and broadcasts are ordinary Exment tables, so their fields, views, permissions and API work as usual.

| Folder | Plugin |
|---|---|
| [`ExmentSns/`](ExmentSns/) | Exment Plugin SNS — internal name `ExmentSns`, URL `/admin/plugins/exment_sns` |

- Exment: **7.3.3 or later** (it uses Feature management and the encryption of secrets)
- In development (0.2.0): the account list, friends, tags, message templates (text, image, buttons), a message to one friend, broadcasts narrowed by tags, broadcasts to everyone, step messages, opt-out, a message log and a dashboard.
- Renamed in 0.2.0 from ExmentLine (Exment Plugin LINE 0.1.0). **It is a new plugin** (another uuid), with no move from ExmentLine: on a site that has ExmentLine, remove ExmentLine and its tables first (see "From ExmentLine" below).
- It is not Exment's LINE notifications for staff (LINE in the system settings). **Use a different LINE channel from the one for notifications** (a channel can have only one webhook URL). Exment's own `line_flex_template` and `line_send_log` are never touched (every table of this plugin starts with `sns_`).

## Its features start off

The plugin has three rows in Feature management (Admin setting → Feature management), **all off when the plugin is installed**. While a row is off, its screens and addresses answer 404.

| Row | What it covers |
|---|---|
| SNS tool (`exment_sns.app`) | The plugin's screens, the every-minute work, the dashboard |
| Send to SNS (`exment_sns.send`) | Every send to an SNS. Off: nothing is sent (what is planned stays and goes on when it is turned on) |
| Webhook from SNS (`exment_sns.webhook`) | The public addresses the SNS call, `/exment-sns/webhook/{sns}/{key}` (one per account) |

"Send to SNS" and "Webhook from SNS" work only while "SNS tool" is on. A demo site (Exment's demo mode) never sends.

## Screens

- **Accounts** (the top screen): the list of the accounts: the SNS (icon and name), the account's name, its state, the friends / followers, the messages sent this month, the last event received. A row opens the account's screen. Below, the list of the SNS; those coming soon say "Coming soon".
- **The account's screen**: state, time zone, quiet hours, the connection settings (SNS admins only), the webhook URL, the last request taken and refused.
- **Dashboard**: all the accounts together, then each account (friends, blocks, sent in 30 days, the month's messages left, charts); it can be narrowed to one account. Also as a "plugin" box of Exment's dashboards.
- **Friends, broadcasts, message log**: can be narrowed to one account.

## Getting started (LINE)

1. Install the plugin and turn on "SNS tool" in Feature management.
2. Press "Setup" in the plugin (it makes the tables and role groups).
3. On the LINE side ([LINE Developers](https://developers.line.biz/)):
   - Create a LINE Official Account and enable the Messaging API (this makes a provider and a channel).
   - Find the **channel ID** and **channel secret** under the channel's "Basic settings".
   - In "Messaging API", turn off LINE's own auto-reply and greeting messages if this plugin sends them.
4. Under "Accounts" in the plugin, press "Add an account", keep the SNS "LINE" and enter the name, time zone, quiet hours ... (one Messaging API channel is one account). On the account's screen enter the **channel ID and channel secret** and press "Test the connection".
   - Access tokens are taken each time from the channel ID and secret, 15 minutes each (recommended). A long-lived token can be pasted instead, but it never expires and is dangerous if it leaks.
   - Values are stored encrypted; the screen only says "set" or "not set", and they never go into a log.
5. Enter the account's **webhook URL** (`https://<site>/exment-sns/webhook/line/<24-character key>`) as the "Webhook URL" in LINE Developers, and turn on "Use webhook" and "**Webhook redelivery**".
6. Turn on "Webhook from SNS" in Feature management and press "Verify" in LINE Developers. When "Last reached by the SNS" on the account's screen gets a time, it is connected.
   - When nothing arrives, the account's screen shows why under "Last request from LINE refused" (`signature_mismatch`: another secret, `key_unknown`: an old URL or the URL of another SNS, `feature_off`: the feature is off, `rate_limited`: too many bad requests, it waits 30 minutes, and so on). The server log has one line `exment_sns webhook refused: <reason> ... provider=line account=<id>` too (never the body or a header).
7. To send, turn on "Send to SNS" in Feature management.

## Roles

The setup makes three role groups (an administrator adds the people).

| Role group | Can |
|---|---|
| SNS admins (`sns_admin_group`) | Accounts and their connection settings (secret, tokens), and everything else |
| SNS staff (`sns_staff_group`) | Friends, tags, message templates, scenarios, broadcast drafts, test sends |
| SNS senders (`sns_sender_group`) | Send, schedule and cancel broadcasts; send to one friend |

Encrypted columns (Exment 7.3.0 or later) are shown masked (****1234) on these screens too. Do not encrypt the names of accounts and friends and the webhook key: nobody could tell them apart.

## How it sends

- **To one friend**: from the friend's screen, a template or a text (uses 1 message of the month).
- **Broadcasts**: SNS staff write a draft in "SNS broadcasts" (account, tags, excluded tags, templates, time) and send a **test** (to the friends marked "Test recipient": their own LINE); then an SNS sender sends it. A change after the test needs a new test. Before sending, the number of friends and the messages left this month are shown, and **nothing is sent when there are not enough**. Narrowed by tags, it is sent 500 friends a call (LINE's multicast). "Everyone" uses LINE's broadcast when nobody opted out, else a multicast that leaves the opted-out friends out. A future time schedules it; it can be canceled until 5 minutes before.
- **Step messages**: an "SNS scenario" (start: follow, tag added, manual or button) and its child "steps" (minutes after or days after at a time, required tags, templates, tags after sending). The every-minute work sends them. Just before a send it checks again: still a friend, not opted out, no stop tag, not in the quiet hours. A friend gets each step once.
- **Greeting**: the account's "Greeting on follow" template, sent as a reply (free).
- **Opt-out**: a friend sends "配信停止" / "stop" (set per account) or taps an `optout` button; "配信再開" / "start" resumes. It can also be changed on the friend's screen.

**Retries**: sends carry a retry key (LINE: `X-Line-Retry-Key`); 429, 5xx and timeouts are tried again after 10 s, 30 s, 2 min and 10 min with the same key. LINE's 409 (already accepted) counts as sent. 400 and 403 are not retried; the reason is kept in the log.

## The SNS (providers)

What differs between the SNS is in a "provider" (`ExmentSns/Providers/`). The rest - accounts, friends, tags, templates, steps, broadcasts, retries, the month's messages, the log - is the same for every SNS.

- `Providers/Provider.php`: the contract (an interface): the key (`line`), the name, the icon, whether it can be used (or is coming soon); sending (to one, to many, to everyone, a reply) and the limits of a send; the webhook's signature, reading its body and what an event does; the month's messages; the form of the connection settings, its checks and the connection test.
- `Providers/Providers.php`: the list: `line` (available), `meta`, `x`, `google` (coming soon: listed as "Coming soon" and nothing else - they send nothing, take no webhook and have no network code).
- `Providers/Line/`: the LINE provider (`LineProvider`) with LINE's API (`LineApi`), signature (`Signature`) and events (`LineEvents`).
- An account (`sns_account`) has the column "SNS" (`provider`: line, meta, x, google; line by default). The friends and broadcasts, and the plugin's tables (secrets, webhook events, messages, step deliveries, daily numbers, the month's messages), carry the SNS of their account too.
- The webhook of each SNS is `/exment-sns/webhook/{sns}/{key}`. A key is not found under the address of another SNS (`key_unknown`); an account of an SNS coming soon is refused with `provider_unavailable`.
- A new SNS: a provider in `Providers/<Name>/`, in place of its "coming soon" entry in `Providers::make()`, its words in the 7 languages and the form of its connection settings (`resources/views/providers/`).

## Next

- The providers of Meta (Facebook pages, Instagram), X and Google (business messages, YouTube ...).
- LINE, stage 2: rich menus, a Flex message editor, narrowcasts by attributes, a one-to-one chat screen, keyword replies, URL click tracking, links to customers and users, tags from form answers.

## Logs and personal data

- Messages sent and received are kept in the "Message log" (a summary, the state, the HTTP status, the SNS's request ID).
- Webhook bodies are removed after 30 days, the content of sends (kept for retries) after 180 days.
- A friend's ID, display name, picture and messages are personal data. Put the purpose and a link to your terms in the greeting template. Consents can be kept in "SNS consents".

## Secrets

- The channel secret and access tokens are kept in `sns_account_secrets`, encrypted with Exment's `Secrets`, never in a custom table. The screens only say "set" or "not set".
- The fields of the form have names Exment's operation log always hides (`system_line_channel_secret`, `access_token`).
- No log line has a secret, a token, or the body or a header of a request (the tests check it).
- `php artisan exment:app-key` moves the plugin's secrets too when APP_KEY changes (`AppKeySecrets`).

## From ExmentLine

ExmentSns is a new plugin; the data of ExmentLine 0.1.x is not moved. On a site that has ExmentLine, remove ExmentLine, then install ExmentSns and run its setup. What ExmentLine made (remove it if you need to):

- Custom tables: `line_channel`, `line_friend`, `line_tag`, `line_template`, `line_scenario`, `line_scenario_step`, `line_broadcast`, `line_consent`
- Plugin tables: `lin_channel_secrets`, `lin_webhook_events`, `lin_messages`, `lin_enrollments`, `lin_deliveries`, `lin_postbacks`, `lin_daily_stats`, `lin_quota`
- Role groups: `line_admin_group`, `line_staff_group`, `line_sender_group`
- The menu entry `exment_line`; the rows of Feature management `exment_line.app`, `exment_line.send`, `exment_line.webhook`

Exment's own `line_flex_template` and `line_send_log` belong to Exment: do not remove them.

## Tests

Nothing is sent to an SNS: a fake LINE (`FakeLine` in `sns/tools/sns-test-lib.php`) and a store in memory.

```
php sns/tools/test-sns-plugin.php    # config, Feature management, 7 languages, tables (no line_), the providers, the account list, secrets
php sns/tools/test-sns-webhook.php   # the SNS in the address, signature, each event once, order, follow/unfollow/message/postback, reasons refused
php sns/tools/test-sns-dbstore-scope.php  # the webhook (no login) reads the custom tables (a stand-in of Exment's scope)
php sns/tools/test-sns-send.php      # retry key, 409, retries, monthly messages, 500 a call, broadcasts
php sns/tools/test-sns-steps.php     # step messages (once each, quiet hours, stops)
node sns/tools/test-sns-ui.js        # the script of the screens
```

## Version history

| Version | What changed |
|---|---|
| 0.2.0 | Renamed from ExmentLine (`ExmentSns`, `exment_sns`, a new uuid). An SNS tool, with what differs between the SNS in providers (LINE only today; Meta, X and Google coming soon). The top screen is the account list; the dashboard adds up the accounts. The tables start with `sns_` (no move from ExmentLine) |
| 0.1.0 | As ExmentLine (Exment Plugin LINE): friends, tags, message templates, a message to one friend, broadcasts, step messages, opt-out, logs, a dashboard |
