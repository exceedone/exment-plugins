# Exment Plugin LINE（LINE 公式アカウント）

**[日本語](#japanese)** | **[English](#english)**

---

<a id="japanese"></a>

## これは何か

LINE 公式アカウント（Messaging API）で、お客さまにメッセージを届けるプラグインです。友だち・タグ・メッセージの型・シナリオ・一斉配信は Exment のふつうのテーブルなので、項目・ビュー・権限・API はそのまま使えます。

| フォルダ | プラグイン |
|---|---|
| [`ExmentLine/`](ExmentLine/) | Exment Plugin LINE — 内部名 `ExmentLine`・URL `/admin/plugins/exment_line` |

- 動く Exment: **7.3.3 以上**（機能の管理と、秘密の暗号化を使います）
- 開発中です（0.1.0）。いまあるのは第 1 段です：友だち・タグ・メッセージの型（テキスト・画像・ボタン）・1 人への送信・タグでしぼった一斉配信・全員への配信・ステップ配信・配信の停止・送った記録・ダッシュボード。
- Exment の社員向けの LINE 通知（システム設定の LINE）とは別のものです。**チャネルは通知用とは別にしてください**（1 つのチャネルには Webhook の URL を 1 つしか置けません）。

## 機能は最初は止まっています

このプラグインには、機能の管理（管理者設定 → 機能の管理）の行が 3 つあり、**入れたときはすべて切れています**。切れているあいだは、その画面やアドレスは 404 になります。

| 行 | 中身 |
|---|---|
| LINE 公式アカウント（`exment_line.app`） | プラグインの画面・毎分の処理・ダッシュボード |
| LINE へ送る（`exment_line.send`） | LINE へのすべての送信。切ると何も送りません（予定は残り、入れると続きから送ります） |
| LINE からの受け口（`exment_line.webhook`） | LINE が呼ぶ公開のアドレス `/exment-line/webhook/{キー}` |

「LINE へ送る」と「LINE からの受け口」は、「LINE 公式アカウント」が入っているときだけ動きます。デモのサイト（Exment のデモモード）では、入れても送りません。

## 使いはじめ

1. プラグインを入れ、機能の管理で「LINE 公式アカウント」を入れます。
2. プラグインの「セットアップ」を押します（テーブル・役割グループを作ります）。
3. LINE 側の用意（[LINE Developers](https://developers.line.biz/)）
   - LINE 公式アカウントを作り、Messaging API を使うようにします（プロバイダーとチャネルができます）。
   - チャネルの「チャネル基本設定」で **チャネル ID** と **チャネルシークレット** を確かめます。
   - 「Messaging API 設定」で、応答メッセージ・あいさつメッセージを、このプラグインで送るなら LINE 側では切ります。
4. プラグインの「チャネル」でチャネルを足し（名前・時間帯・送らない時間など）、チャネルの画面で **チャネル ID とチャネルシークレット** を入れて「接続を確かめる」を押します。
   - アクセストークンは、チャネル ID とシークレットから、そのつど 15 分のトークンを取ります（おすすめ）。長期のトークンを貼ることもできますが、期限がないので、もれると危険です。
   - 入れた値は暗号化して保存し、画面には「設定済み／未設定」しか出しません。ログにも出しません。
5. チャネルの画面にある **Webhook の URL**（`https://<サイト>/exment-line/webhook/<24 文字のキー>`）を、LINE Developers の「Webhook URL」に入れ、「Webhook の利用」と「**Webhook の再送**」をオンにします。
6. 機能の管理で「LINE からの受け口」を入れ、LINE Developers の「検証」を押します。チャネルの画面の「LINE から最後に届いた日時」が入れば、つながっています。
   - 届かないときは、チャネルの画面の「最後に断った LINE のリクエスト」に理由が出ます（`signature_mismatch`＝シークレットちがい、`key_unknown`＝古い URL、`feature_off`＝機能が止まっている、`rate_limited`＝正しくないリクエストが続いて 30 分待ち など）。サーバーのログにも `exment_line webhook refused: <理由>` の 1 行が出ます（本文やヘッダーは出しません）。
7. 送るときは、機能の管理で「LINE へ送る」を入れます。

## 役割

セットアップが 3 つの役割グループを作ります（人は管理者が入れます）。

| 役割グループ | できること |
|---|---|
| LINE 管理者 | チャネルと接続の設定（シークレット・トークン）、ほかのすべて |
| LINE 担当 | 友だち・タグ・メッセージの型・シナリオ・一斉配信の下書き、テスト送信 |
| LINE 送信者 | 一斉配信を送る・予約する・取り消す、1 人に送る |

## 送り方

- **1 人へ**：友だちの画面から、型か文を送ります（月の通数を 1 通使います）。
- **一斉配信**：LINE 担当が「LINE 一斉配信」に下書きを作り（チャネル・タグ・除くタグ・型・日時）、**テスト送信**（友だちの「テスト送信先」をはいにした、自分の LINE あて）をしてから、LINE 送信者が送ります。テストのあとで中身を変えると、もう一度テストが要ります。送る前に人数と月の残りを出し、**足りなければ送りません**。タグでしぼると 500 人ずつに分けて送ります（multicast）。「全員」は、配信を止めた人がいなければ LINE の一斉送信（broadcast）、いれば multicast で、止めた人を除きます。日時が先なら予約になり、5 分前まで取り消せます。
- **ステップ配信**：「LINE シナリオ」（始まり：友だち追加・タグが付いた・手で／ボタンで）と、その子の「各通」（何分後／何日後の何時・送る条件のタグ・型・送ったあとのタグ）。毎分の処理が送ります。送る直前に、友だちか・配信を止めていないか・やめるタグがないか・送らない時間でないかを見直します。同じ人に同じ通は 1 回だけです。
- **あいさつ**：チャネルの「友だち追加のあいさつ」の型を、返事（無料）で送ります。
- **配信の停止**：友だちが「配信停止」（チャネルで変えられます）と送るか、ボタンの `optout` で止まり、「配信再開」で戻ります。友だちの画面からも変えられます。

**やり直し**：送信には `X-Line-Retry-Key` を付け、429・5xx・タイムアウトは 10 秒・30 秒・2 分・10 分あとに同じキーでやり直します。LINE が 409（受け付け済み）を返したら、送れたものとして扱います。400・403 はやり直さず、理由を記録に残します。

## 記録と個人情報

- 送った・受けたメッセージは「送信の記録」に残ります（中身の要約・状態・HTTP の番号・LINE のリクエスト ID）。
- Webhook の本文は 30 日、送った中身（やり直し用）は 180 日で消します。
- 友だちの userId・表示名・画像・やりとりは個人情報です。利用目的や規約へのリンクを、あいさつの型に入れてください。同意は「LINE 同意」に残せます。

## このあと（第 2 段）

リッチメニュー・Flex メッセージの作成画面・属性でしぼる配信（narrowcast）・1 対 1 のチャット画面・キーワードの自動返事・URL のクリックの計測・顧客やユーザーとのつなぎ・フォームの回答でタグ。

## テスト

LINE には送りません。偽の LINE（`line/tools/line-test-lib.php` の `FakeLine`）とメモリーの上のストアで確かめます。

```
php line/tools/test-line-plugin.php    # 設定・機能の管理・7 言語・テーブル・秘密
php line/tools/test-line-webhook.php   # 署名・同じイベントは 1 回・順番・follow/unfollow/message/postback・断った理由
php line/tools/test-line-dbstore-scope.php  # ログインのない Webhook でもカスタムテーブルが読める（Exment の絞りこみの代わり）
php line/tools/test-line-send.php      # Retry-Key・409・やり直し・月の通数・500 人ずつ・一斉配信
php line/tools/test-line-steps.php     # ステップ配信（1 回だけ・送らない時間・止まる条件）
node line/tools/test-line-ui.js        # 画面のスクリプト
```

---

<a id="english"></a>

## What this is

A plugin that sends messages to your customers through a LINE Official Account (Messaging API). Friends, tags, message templates, scenarios and broadcasts are ordinary Exment tables, so their fields, views, permissions and API work as usual.

| Folder | Plugin |
|---|---|
| [`ExmentLine/`](ExmentLine/) | Exment Plugin LINE — internal name `ExmentLine`, URL `/admin/plugins/exment_line` |

- Exment: **7.3.3 or later** (it uses Feature management and the encryption of secrets)
- In development (0.1.0). The first stage is here: friends, tags, message templates (text, image, buttons), a message to one friend, broadcasts narrowed by tags, broadcasts to everyone, step messages, opt-out, a message log and a dashboard.
- It is not Exment's LINE notifications for staff (LINE in the system settings). **Use a different channel from the one for notifications** (a channel can have only one webhook URL).

## Its features start off

The plugin has three rows in Feature management (Admin setting → Feature management), **all off when the plugin is installed**. While a row is off, its screens and address answer 404.

| Row | What it covers |
|---|---|
| LINE Official Account (`exment_line.app`) | The plugin's screens, the every-minute work, the dashboard |
| Send to LINE (`exment_line.send`) | Every send to LINE. Off: nothing is sent (what is planned stays and goes on when it is turned on) |
| Webhook from LINE (`exment_line.webhook`) | The public address LINE calls, `/exment-line/webhook/{key}` |

"Send to LINE" and "Webhook from LINE" work only while "LINE Official Account" is on. A demo site (Exment's demo mode) never sends.

## Getting started

1. Install the plugin and turn on "LINE Official Account" in Feature management.
2. Press "Setup" in the plugin (it makes the tables and role groups).
3. On the LINE side ([LINE Developers](https://developers.line.biz/)):
   - Create a LINE Official Account and enable the Messaging API (this makes a provider and a channel).
   - Find the **channel ID** and **channel secret** under the channel's "Basic settings".
   - In "Messaging API", turn off LINE's own auto-reply and greeting messages if this plugin sends them.
4. Under "Channels" in the plugin, add a channel (name, time zone, quiet hours ...), then on its screen enter the **channel ID and channel secret** and press "Test the connection".
   - Access tokens are taken each time from the channel ID and secret, 15 minutes each (recommended). A long-lived token can be pasted instead, but it never expires and is dangerous if it leaks.
   - Values are stored encrypted; the screen only says "set" or "not set", and they never go into a log.
5. Enter the channel's **webhook URL** (`https://<site>/exment-line/webhook/<24-character key>`) as the "Webhook URL" in LINE Developers, and turn on "Use webhook" and "**Webhook redelivery**".
6. Turn on "Webhook from LINE" in Feature management and press "Verify" in LINE Developers. When "Last reached by LINE" on the channel's screen gets a time, it is connected.
   - When nothing arrives, the channel's screen shows why under "Last request from LINE refused" (`signature_mismatch`: another secret, `key_unknown`: an old URL, `feature_off`: the feature is off, `rate_limited`: too many bad requests, it waits 30 minutes, and so on). The server log has one line `exment_line webhook refused: <reason>` too (never the body or a header).
7. To send, turn on "Send to LINE" in Feature management.

## Roles

The setup makes three role groups (an administrator adds the people).

| Role group | Can |
|---|---|
| LINE admins | Channels and their connection settings (secret, tokens), and everything else |
| LINE staff | Friends, tags, message templates, scenarios, broadcast drafts, test sends |
| LINE senders | Send, schedule and cancel broadcasts; send to one friend |

## How it sends

- **To one friend**: from the friend's screen, a template or a text (uses 1 message of the month).
- **Broadcasts**: LINE staff write a draft in "LINE broadcasts" (channel, tags, excluded tags, templates, time) and send a **test** (to the friends marked "Test recipient": their own LINE); then a LINE sender sends it. A change after the test needs a new test. Before sending, the number of friends and the messages left this month are shown, and **nothing is sent when there are not enough**. Narrowed by tags, it is sent 500 friends a call (multicast). "Everyone" uses LINE's broadcast when nobody opted out, else a multicast that leaves the opted-out friends out. A future time schedules it; it can be canceled until 5 minutes before.
- **Step messages**: a "LINE scenario" (start: follow, tag added, manual or button) and its child "steps" (minutes after or days after at a time, required tags, templates, tags after sending). The every-minute work sends them. Just before a send it checks again: still a friend, not opted out, no stop tag, not in the quiet hours. A friend gets each step once.
- **Greeting**: the channel's "Greeting on follow" template, sent as a reply (free).
- **Opt-out**: a friend sends "配信停止" / "stop" (set per channel) or taps an `optout` button; "配信再開" / "start" resumes. It can also be changed on the friend's screen.

**Retries**: sends carry `X-Line-Retry-Key`; 429, 5xx and timeouts are tried again after 10 s, 30 s, 2 min and 10 min with the same key. LINE's 409 (already accepted) counts as sent. 400 and 403 are not retried; the reason is kept in the log.

## Logs and personal data

- Messages sent and received are kept in the "Message log" (a summary, the state, the HTTP status, LINE's request ID).
- Webhook bodies are removed after 30 days, the content of sends (kept for retries) after 180 days.
- A friend's userId, display name, picture and messages are personal data. Put the purpose and a link to your terms in the greeting template. Consents can be kept in "LINE consents".

## Next (stage 2)

Rich menus, a Flex message editor, narrowcasts by attributes, a one-to-one chat screen, keyword replies, URL click tracking, links to customers and users, tags from form answers.

## Tests

Nothing is sent to LINE: a fake LINE (`FakeLine` in `line/tools/line-test-lib.php`) and a store in memory.

```
php line/tools/test-line-plugin.php    # config, Feature management, 7 languages, tables, secrets
php line/tools/test-line-webhook.php   # signature, each event once, order, follow/unfollow/message/postback, reasons refused
php line/tools/test-line-dbstore-scope.php  # the webhook (no login) reads the custom tables (a stand-in of Exment's scope)
php line/tools/test-line-send.php      # retry key, 409, retries, monthly messages, 500 a call, broadcasts
php line/tools/test-line-steps.php     # step messages (once each, quiet hours, stops)
node line/tools/test-line-ui.js        # the script of the screens
```
