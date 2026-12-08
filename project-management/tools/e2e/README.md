# Browser checks of ExmentPM (not run by the CI)

Run against a test site with ExmentPM installed (the test data user `admin` / `adminadmin`),
with [playwright-core](https://www.npmjs.com/package/playwright-core) and an installed Edge
(`channel: 'msedge'`). The site address is `http://localhost:8107` in the files; change `BASE`.

- `pm-key-search.e2e.js '<json>' <out dir>`: in project B's list, an issue of project A found by
  its issue key, by A's key-number, by the number alone and from the address (`#issues?kw=`), and
  first in the bar's search. The JSON is `{"a": url of A, "b": url of B, "id", "ik", "key"}`.
- `pm-script-update.e2e.js <path of a project page>`: the page boots the script it asks for, and
  with an older copy left in the tab (as through pjax after an update) reads its own one.
- `pm-issue-panel.e2e.js <project code> [out dir]`: an issue opened over the list it was clicked in (the
  panel from the right), from the dashboard and from the project's issue list: the address takes the
  issue's hash, the frame reads the light page of the issue (one request), next follows the list, Esc and
  Back close it, a phone's width. `PM_BASE` is the site
  address (default `http://localhost:8107`).
