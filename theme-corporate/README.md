# Exment Plugin Theme Corporate

A theme of the look of the site for a company site or an internal portal (ISS03011). It needs Exment 7.3.3 or later, with the feature "site theme" turned on.

- Deep blue colors (the CSS variables of the modern design), a navy side menu, a white header with a thin line in the accent color.
- A company footer: the site name, the year, and links (`settings.footer_links` of theme.json).
- A login page in two columns: a picture on the left, the form on the right. On a phone, the picture is a band at the top.
- The dark mode keeps its own colors: the colors of `assets/corporate.css` are variables changed for `body.exm-dark` and `body.exm-dark-auto`.

## Install
1. Zip the inside of `ExmentThemeCorporate` (`config.json` at the top of the zip).
2. Upload it on the plugins page.
3. Choose "企業 (Corporate)" in Appearance.

## Files
| File | What it does |
|---|---|
| `config.json` | the plugin (type `theme`) |
| `theme.json` | the parent (`standard`), the colors (`variables`), the stylesheet (`css`), the links of the footer (`settings`) |
| `views/admin/partials/footer.blade.php` | the company footer (Exment has none of its own) |
| `assets/corporate.css` | the header, the side menu, the footer, the login page |
| `assets/login.svg` | the picture of the login page |
