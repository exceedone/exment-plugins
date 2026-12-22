# Browser checks of ExmentPM (not run by the CI)

Run against a test site with ExmentPM installed (the test data user `admin` / `adminadmin`),
with [playwright-core](https://www.npmjs.com/package/playwright-core) and an installed Edge
(`channel: 'msedge'`). The site address (with the admin prefix, for example `http://localhost:18080/app`) is `PM_BASE`, `http://localhost:8107` when not given.

- `pm-key-search.e2e.js '<json>' <out dir>`: in project B's list, an issue of project A found by
  its issue key, by A's key-number, by the number alone and from the address (`#issues?kw=`), and
  first in the bar's search. The JSON is `{"a": url of A, "b": url of B, "id", "ik", "key"}`.
- `pm-script-update.e2e.js <path of a project page>`: the page boots the script it asks for, and
  with an older copy left in the tab (as through pjax after an update) reads its own one.
- `pm-issue-panel.e2e.js <project code> [out dir]`: an issue opened over the list it was clicked in (the
  panel from the right), from the dashboard and from the project's issue list: the address takes the
  issue's hash, the frame reads the light page of the issue (one request), next follows the list, Esc and
  Back close it, a phone's width.
- `pm-settings-lazy.e2e.js <project code> [out dir]`: the settings tab's pane is not in the page; the tab reads it
  (one request, `?pp_settings=1`) and its sections work; a direct link (`#settings`) and a pointer resting on
  the tab read it too. With `PM_MEMBER` / `PM_MEMBER_PASSWORD` (a member who may not manage): no tab, no pane,
  and the pane asked for alone is refused (403).
- `pm-files-once.e2e.js <project code>`: the /files requests when an issue of many attachments and pictures is opened
  (its own address, and in the panel from the list), by file and by address; `PM_CHANNEL=chrome` for Chrome.
- `pm-file-urls.e2e.js <project code>`: the pictures of an issue by Exment's short-lived addresses (POST files/urls);
  `PM_MODE` says what the entry answers on the test site (ok, some, 404, 422, slow, broken, none, real): every picture
  shown, no short-lived address in a link or in localStorage, one request for the addresses, the fallbacks.
- `pm-file-urls-copy.e2e.js <project code>`: a short-lived address never goes into text that is kept: the issue's
  text copied from the page carries the pictures' own addresses, and a short address pasted into the comment box
  goes in as the picture's own.
