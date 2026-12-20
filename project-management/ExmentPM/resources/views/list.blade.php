@php
    use App\Plugins\ExmentPM\PortalDefinition;

    $t = function ($key, $args = []) {
        return PortalDefinition::trans('dash.' . $key, $args);
    };
    $kpi = $dashboard['kpi'];
    $tabs = $dashboard['tabs'];
    $firstTab = intval($kpi['unread'] ?? 0) > 0 ? 'unread' : 'assigned';
    $meId = intval($dashboard['me'] ?? 0);
    // the buttons of each panel (the script puts them in)
    $panelWords = ['fold' => $t('panel_fold'), 'up' => $t('panel_up'), 'down' => $t('panel_down'), 'hide' => $t('panel_hide')];

    // Tab order is the reading order of the screen: what is mine, what is
    // late, what I started, what I am watching, what I finished, where I was.
    $tabList = [
        // what others changed since I looked: first, and open when there is any
        'unread' => $t('tab_unread'),
        'assigned' => $t('tab_assigned'),
        'overdue' => $t('tab_overdue'),
        'soon' => $t('tab_soon'),
        'created' => $t('tab_created'),
        // comments somebody asked me to confirm.
        'review' => $t('tab_review'),
        'watched' => $t('tab_watched'),
        'closed' => $t('tab_closed'),
    ];

    // The launch menu a project row grows on hover - Backlog's, minus the
    // features the portal does not have (documents, git). Each entry is a
    // hash the portal's router already answers.
    $launch = [
        ['new', PortalDefinition::trans('add_issue'), 'fa-plus'],
        ['issues', PortalDefinition::trans('tab_issues'), 'fa-list-ul'],
        ['board', PortalDefinition::trans('tab_board'), 'fa-columns'],
        ['gantt', PortalDefinition::trans('tab_gantt'), 'fa-tasks'],
        ['burndown', PortalDefinition::trans('tab_burndown'), 'fa-line-chart'],
        ['wiki', PortalDefinition::trans('tab_wiki'), 'fa-book'],
        ['files', PortalDefinition::trans('tab_files'), 'fa-folder-o'],
    ];

    // Column captions of the project list. The numbers sit
    // in fixed columns under one caption instead of repeating the word in
    // every row; the captions are the existing "未完了 :count" strings with
    // the count left out, so no new language key is needed.
    $colLabel = function ($key) use ($t) {
        return trim($t($key, ['count' => '']));
    };
@endphp

{{-- Scoped to .pp-dash: this page renders inside the Exment admin layout,
     which has no portal stylesheet of its own. --}}
<style>
.pp-dash{--d-line:#dfe5ea;--d-text:#33434f;--d-mute:#8a97a3;--d-accent:var(--exm-ui-accent,#4cae93);--d-red:#e5544b;--d-amber:#eda62a;
    --d-line2:#eef2f5;--d-sub:#8a97a3;--d-accent-d:var(--exm-ui-accent-strong,#3d9a80);--d-hover:var(--exm-ui-accent-soft,#f2f8f5);--d-chip:#eef3f6;--d-ink2:#51616f;
    color:var(--d-text);font-size:13px;}
.pp-dash a{color:inherit;text-decoration:none;}
.pp-dash .pp-panel{background:#fff;border:1px solid var(--d-line);border-radius:8px;margin-bottom:16px;overflow:hidden;}
.pp-dash .pp-ph{display:flex;align-items:center;gap:10px;padding:11px 16px;border-bottom:1px solid var(--d-line);
    font-weight:700;font-size:13.5px;background:#fbfcfd;}
.pp-dash .pp-ph .pp-ph-right{margin-left:auto;font-weight:400;font-size:12px;}

/* two columns, projects in the top-left corner ------------------------- */
.pp-dash .pp-wrap{display:grid;grid-template-columns:minmax(0,1.25fr) minmax(0,1fr);gap:16px;align-items:start;}
@media (max-width:1100px){.pp-dash .pp-wrap{grid-template-columns:minmax(0,1fr);}}
/* Everything in the left column sizes itself by the column, not by the
   window: the sidebar and the two column grid make the window width a poor
   guide to the room a row really has. */
.pp-dash .pp-left{container-type:inline-size;container-name:ppl;}

/* project list ---------------------------------------
   One project per line, like the project menu of the top bar: the name
   takes what is left, everything after it is a fixed-width column packed
   to the right. A child row is indented by its padding only, so the
   columns of parents and children stand in one line whatever the depth or
   the length of the name. The caption row uses the same cells. */
.pp-dash .pp-pjpanel{overflow:visible;position:relative;z-index:2;}
.pp-dash .pp-pjpanel>.pp-ph{border-radius:7px 7px 0 0;}
.pp-dash .pp-pjlist>:last-child{border-radius:0 0 7px 7px;}
.pp-dash .pp-ph .pp-ph-n{background:var(--d-chip);border-radius:9px;padding:0 7px;font-size:11px;font-weight:700;
    color:var(--d-ink2);margin-left:-3px;}
.pp-dash .pp-pjh,.pp-dash .pp-pj{display:flex;align-items:center;gap:8px;padding:0 10px 0 14px;}
.pp-dash .pp-pjh{height:24px;border-bottom:1px solid var(--d-line2);font-size:10.5px;font-weight:700;
    color:var(--d-mute);white-space:nowrap;}
.pp-dash .pp-pjh .sp{flex:1 1 0;min-width:0;}
.pp-dash .pp-pj{position:relative;min-height:34px;border-bottom:1px solid var(--d-line2);cursor:pointer;}
.pp-dash .pp-pj:last-child{border-bottom:0;}
.pp-dash .pp-pj:hover,.pp-dash .pp-pj:focus-within,.pp-dash .pp-pj.open{background:var(--d-hover);}
.pp-dash .pp-pj.open{z-index:5;}
.pp-dash .pp-pj.arch{background:#f6f7f8;}
.pp-dash .pp-pj.arch .pp-pj-name{color:var(--d-ink2);}
.pp-dash .pp-pj-l1{flex:1 1 0;min-width:0;display:flex;align-items:center;gap:6px;}
.pp-dash .pp-pj-name{flex:0 1 auto;min-width:0;font-size:13.5px;font-weight:700;line-height:1.3;padding:3px 0;
    overflow:hidden;display:-webkit-box;-webkit-box-orient:vertical;-webkit-line-clamp:2;overflow-wrap:anywhere;}
.pp-dash .pp-pj-name:hover{text-decoration:underline;color:var(--d-accent-d);}
.pp-dash .pp-pj-up{flex:0 2 auto;min-width:0;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;
    color:var(--d-mute);font-size:10.5px;}
.pp-dash .pp-pj .ar{flex:none;background:#7f8c8d;color:#fff;border-radius:20px;padding:0 7px;font-size:10px;
    font-weight:700;line-height:1.6;white-space:nowrap;}
/* the fixed columns - caption row and project rows share these widths */
/* S12: the name gets the room - the key column is narrower (the key is cut
   with … and has its tooltip), and the name may take a second line. */
.pp-dash .pp-pjlist .cd{flex:none;width:104px;box-sizing:border-box;}
.pp-dash .pp-pjlist .ps{flex:none;width:56px;text-align:center;overflow:hidden;line-height:1;}
.pp-dash .pp-pjlist .pg{flex:none;width:84px;display:flex;align-items:center;justify-content:flex-end;gap:6px;}
.pp-dash .pp-pjlist .op{flex:none;width:46px;text-align:right;}
.pp-dash .pp-pjlist .od{flex:none;width:52px;text-align:right;}
.pp-dash .pp-pjlist .mi{flex:none;width:64px;text-align:right;}
.pp-dash .pp-pjh [title]{cursor:help;}
.pp-dash .pp-pjlist .mo{flex:none;width:24px;}
.pp-dash .pp-pj .cd{overflow:hidden;line-height:1;}
.pp-dash .pp-pj .cd .k{display:inline-block;max-width:100%;box-sizing:border-box;vertical-align:middle;overflow:hidden;
    text-overflow:ellipsis;white-space:nowrap;background:var(--d-chip);border-radius:3px;padding:0 6px;line-height:1.7;
    font-size:10.5px;font-weight:700;color:var(--d-ink2);font-family:Menlo,Consolas,monospace;}
.pp-dash .pp-pj .pill{display:inline-block;max-width:100%;box-sizing:border-box;overflow:hidden;text-overflow:ellipsis;
    white-space:nowrap;vertical-align:middle;color:#fff;border-radius:20px;padding:0 7px;font-size:10px;font-weight:700;line-height:1.6;}
.pp-dash .pp-pj .pj-bar{flex:none;width:44px;height:5px;border-radius:3px;background:#e6ecf0;overflow:hidden;}
.pp-dash .pp-pj .pj-bar i{display:block;height:100%;background:var(--d-accent);border-radius:3px;}
.pp-dash .pp-pj .pc{flex:none;width:34px;text-align:right;font-size:11.5px;color:var(--d-mute);}
.pp-dash .pp-pj .pg,.pp-dash .pp-pj .op,.pp-dash .pp-pj .od,.pp-dash .pp-pj .mi{font-variant-numeric:tabular-nums;white-space:nowrap;}
.pp-dash .pp-pj .op,.pp-dash .pp-pj .od,.pp-dash .pp-pj .mi{font-size:12.5px;font-weight:700;}
.pp-dash .pp-pj .op{color:var(--d-ink2);}
.pp-dash .pp-pj .op.z{color:#c3ccd4;font-weight:400;}
.pp-dash .pp-pj .od{color:var(--d-red);}
.pp-dash .pp-pj .mi{color:var(--d-accent-d);}
.pp-dash .pp-pjh .pg{display:block;text-align:right;}

/* Launch links. They used to replace the numbers while the row was hovered,
   which hid exactly what the eye was reading across and could not be
   reached by touch at all. Now a small menu behind the "..." button of
   the row. */
.pp-dash .pp-pj-more{width:24px;height:24px;border:0;background:none;border-radius:5px;padding:0;cursor:pointer;
    color:#b3bec7;font-size:13px;line-height:1;}
.pp-dash .pp-pj:hover .pp-pj-more{color:var(--d-mute);}
.pp-dash .pp-pj-more:hover,.pp-dash .pp-pj:hover .pp-pj-more:hover,
.pp-dash .pp-pj-more[aria-expanded="true"]{background:#e3ece8;color:var(--d-accent-d);}
.pp-dash .pp-pj-more:focus-visible{outline:2px solid var(--d-accent);outline-offset:1px;}
.pp-dash .pp-launch{position:absolute;right:8px;top:calc(100% - 3px);z-index:20;min-width:180px;background:#fff;
    border:1px solid var(--d-line);border-radius:8px;box-shadow:0 8px 24px rgba(15,42,60,.16);padding:5px 0;cursor:default;}
.pp-dash .pp-launch[hidden]{display:none;}
.pp-dash .pp-launch.up{top:auto;bottom:calc(100% - 3px);}
.pp-dash .pp-launch a{display:flex;align-items:center;gap:9px;padding:6px 14px;font-size:12.5px;white-space:nowrap;}
.pp-dash .pp-launch a i{flex:none;width:14px;text-align:center;color:var(--d-mute);}
.pp-dash .pp-launch a:hover,.pp-dash .pp-launch a:focus-visible{background:var(--d-hover);outline:0;}
.pp-dash .pp-launch a:hover i{color:var(--d-accent-d);}
.pp-dash .pp-launch .sep{border-top:1px solid var(--d-line2);margin:4px 0;}

.pp-dash .pp-star{border:0;background:none;cursor:pointer;padding:1px 2px;font-size:14px;color:#c9d2d9;line-height:1;flex:none;width:20px;}
.pp-dash .pp-star:hover{color:var(--d-amber);}
.pp-dash .pp-star[aria-pressed="true"]{color:var(--d-amber);}

/* Narrow column: the bar goes first, then the key, then the percentage and
   the state - the name and the three counts always stay. */
@container ppl (max-width:680px){
    .pp-dash .pp-pjlist .pj-bar{display:none;}
    .pp-dash .pp-pjlist .pg{width:34px;}
}
@container ppl (max-width:600px){
    .pp-dash .pp-pjlist .cd{display:none;}
}
@container ppl (max-width:470px){
    .pp-dash .pp-pjlist .pg{display:none;}
}
@container ppl (max-width:420px){
    .pp-dash .pp-pjlist .ps{display:none;}
    .pp-dash .pp-pjh,.pp-dash .pp-pj{gap:6px;padding:0 6px 0 8px;}
    .pp-dash .pp-pjh{font-size:10px;}
    .pp-dash .pp-pjlist .op{width:40px;}
    .pp-dash .pp-pjlist .od{width:42px;}
    .pp-dash .pp-pjlist .mi{width:30px;}
    .pp-dash .pp-pj{min-height:38px;}
    .pp-dash .pp-pj-name{white-space:normal;overflow-wrap:anywhere;line-height:1.3;padding:4px 0;}
}

/* a phone. Taps of 44px for the star, the menu, the panel links and
   the tabs; the column captions wrap instead of being cut (「自分の担当」). */
@media (max-width:760px){
    .pp-dash .pp-star{min-width:36px;min-height:44px;display:inline-flex;align-items:center;justify-content:center;}
    .pp-dash .pp-pj-more,.pp-dash .pp-pjlist .pp-pj-more{width:44px;height:44px;}
    .pp-dash .pp-ph-right a,.pp-dash .pp-dfold a{display:inline-flex;align-items:center;min-height:44px;}
    .pp-dash .pp-bypa{min-height:44px;}
    .pp-dash .pp-tabs button{min-height:44px;}
    .pp-dash .pp-pjh span{white-space:normal;line-height:1.15;overflow-wrap:anywhere;}
}
/* project tree on the dashboard (fold, drag) */
.pp-dash .pp-pj[hidden]{display:none !important;}
.pp-dash .pp-dtgl-slot{flex:none;width:16px;display:inline-flex;justify-content:center;}
.pp-dash .pp-dtgl{border:0;background:none;padding:4px 2px;color:var(--d-sub);font-size:10px;line-height:1;cursor:pointer;}
.pp-dash .pp-dtgl:hover{color:var(--d-accent-d);}
.pp-dash .pp-pj.kid .pp-pj-name{font-weight:600;}
.pp-dash .pp-pj.dragging{opacity:.45;}
.pp-dash .pp-pj.drop-before{box-shadow:inset 0 3px 0 var(--d-accent);}
.pp-dash .pp-pj.drop-after{box-shadow:inset 0 -3px 0 var(--d-accent);}
.pp-dash .pp-dfold{font-size:11.5px;font-weight:400;color:var(--d-sub);margin-left:6px;white-space:nowrap;}
.pp-dash .pp-dfold a{color:var(--d-accent-d);font-weight:700;cursor:pointer;}
.pp-dash .pp-dfold a:hover,.pp-dash .pp-ph-right a:hover{text-decoration:underline;}
.pp-dash .pp-ph-right a{color:var(--d-accent-d);font-weight:700;white-space:nowrap;}
.pp-dash .pp-pjpanel>.pp-ph{flex-wrap:wrap;row-gap:4px;}

/* KPI ------------------------------------------------------------------ */
/* Four in a row, or two by two when the column is narrow - never three and
   one left over. */
/* One row of five across the page, above both columns; three and two on narrower screens. */
.pp-dash .pp-kpi{display:grid;grid-template-columns:repeat(5,minmax(0,1fr));gap:10px;margin-bottom:16px;}
@media (max-width:900px){.pp-dash .pp-kpi{grid-template-columns:repeat(3,minmax(0,1fr));}}
@media (max-width:560px){.pp-dash .pp-kpi{grid-template-columns:repeat(2,minmax(0,1fr));}}
.pp-dash .pp-kpi button{display:flex;flex-direction:column;gap:1px;text-align:left;background:#fff;
    border:1px solid var(--d-line);border-left:4px solid var(--d-accent);border-radius:8px;padding:9px 13px;
    cursor:pointer;font:inherit;color:inherit;width:100%;transition:box-shadow .12s,transform .12s;}
.pp-dash .pp-kpi button:hover{box-shadow:0 2px 10px rgba(51,67,79,.13);transform:translateY(-1px);}
.pp-dash .pp-kpi button:focus-visible{outline:2px solid var(--d-accent);outline-offset:2px;}
.pp-dash .pp-kpi .n{font-size:22px;font-weight:700;line-height:1.15;font-variant-numeric:tabular-nums;}
.pp-dash .pp-kpi .l{font-size:11.5px;font-weight:700;}
.pp-dash .pp-kpi .h{font-size:10.5px;color:var(--d-mute);}
.pp-dash .pp-kpi .k-overdue{border-left-color:var(--d-red);}
.pp-dash .pp-kpi .k-overdue .n{color:var(--d-red);}
.pp-dash .pp-kpi .k-soon{border-left-color:var(--d-amber);}
.pp-dash .pp-kpi .k-soon .n{color:#b9791a;}
.pp-dash .pp-kpi .k-closed{border-left-color:#7f8c8d;}
.pp-dash .pp-kpi .k-unread{border-left-color:#3c8dbc;}
.pp-dash .pp-kpi .k-unread .n{color:#2f79a8;}

/* my issues ------------------------------------------------------------ */
/* Wraps rather than scrolls: the strip showed no scrollbar, so at 1440px the
   last tab was cut in half and below that it was gone, with nothing to say
   there was more. */
.pp-dash .pp-tabs{display:flex;flex-wrap:wrap;gap:0;padding:0 10px;border-bottom:1px solid var(--d-line);background:#fbfcfd;}
.pp-dash .pp-tabs button{border:0;background:none;font:inherit;color:var(--d-mute);cursor:pointer;padding:9px 7px;
    border-bottom:2px solid transparent;white-space:nowrap;font-size:12.5px;}
.pp-dash .pp-tabs button:hover{color:var(--d-text);}
.pp-dash .pp-tabs button[aria-selected="true"]{color:var(--d-text);font-weight:700;border-bottom-color:var(--d-accent);}
.pp-dash .pp-tabs .c{display:inline-block;margin-left:5px;background:var(--d-chip);border-radius:9px;padding:0 6px;
    font-size:11px;font-weight:700;color:var(--d-ink2);}
.pp-dash .pp-tabs button[aria-selected="true"] .c{background:var(--d-accent);color:#fff;}

/* Same cap as the feed, plus a floor so an empty tab does not collapse the
   panel to a strip and make the two columns look broken. */
.pp-dash [data-body]{min-height:180px;max-height:520px;overflow-y:auto;overscroll-behavior:contain;}
/* Fixed columns here as well: project, key, then the subject taking the
   rest, then priority, state and due date in slots of their own, so a
   short state name no longer pulls the priority badge sideways. */
.pp-dash .pp-row{display:flex;align-items:center;gap:10px;padding:0 16px;min-height:35px;border-bottom:1px solid var(--d-line2);}
.pp-dash .pp-row:last-child{border-bottom:0;}
.pp-dash .pp-row:hover{background:var(--d-hover);}
.pp-dash .pp-row .pj{flex:none;width:80px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;
    font-size:11px;color:var(--d-mute);}
.pp-dash .pp-row .key{flex:none;width:134px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;
    font-size:11.5px;font-weight:700;color:#3c8dbc;font-family:Menlo,Consolas,monospace;}
.pp-dash .pp-row .sub{flex:1 1 0;min-width:0;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;}
.pp-dash .pp-row:hover .sub{text-decoration:underline;}
.pp-dash .pp-row .prs{flex:none;width:40px;text-align:center;line-height:1;}
.pp-dash .pp-row .sts{flex:none;width:74px;text-align:center;line-height:1;}
.pp-dash .pp-row .st,.pp-dash .pp-row .pr{display:inline-block;max-width:100%;box-sizing:border-box;overflow:hidden;
    text-overflow:ellipsis;white-space:nowrap;vertical-align:middle;color:#fff;border-radius:20px;font-weight:700;line-height:1.6;}
.pp-dash .pp-row .st{padding:0 9px;font-size:10.5px;}
.pp-dash .pp-row .pr{padding:0 8px;font-size:10px;}
.pp-dash .pp-row .due{flex:none;font-size:11.5px;color:var(--d-mute);width:84px;text-align:right;white-space:nowrap;
    font-variant-numeric:tabular-nums;}
.pp-dash .pp-row .due.late{color:var(--d-red);font-weight:700;}
.pp-dash .pp-row .due.soon{color:#b9791a;font-weight:700;}
/* The key already starts with the project code, so the project name is the
   first to go; then the priority; a phone keeps key, subject, state, due. */
@container ppl (max-width:700px){.pp-dash .pp-row .pj{display:none;}}
@container ppl (max-width:560px){
    .pp-dash .pp-row .prs{display:none;}
    .pp-dash .pp-row .key{width:auto;max-width:134px;}
}
@container ppl (max-width:420px){
    .pp-dash .pp-row{flex-wrap:wrap;gap:2px 8px;padding:7px 12px;}
    .pp-dash .pp-row .key{order:1;max-width:none;flex:1 1 0;}
    .pp-dash .pp-row .sts{order:2;width:auto;}
    .pp-dash .pp-row .due{order:3;width:auto;}
    .pp-dash .pp-row .sub{order:4;flex:1 1 100%;}
}
/* the parent issue at the start of the second line, small and grey (the subject keeps its place
   in the first line); 「親ごと」 puts the rows of each parent under a line of its own instead */
.pp-dash .pp-sr{position:absolute;width:1px;height:1px;margin:-1px;padding:0;overflow:hidden;clip:rect(0,0,0,0);white-space:nowrap;border:0;}
.pp-dash .pp-prow{border-bottom:1px solid var(--d-line2);}
.pp-dash .pp-prow:last-child{border-bottom:0;}
.pp-dash .pp-prow .pp-row{border-bottom:0;}
.pp-dash .pp-prow:hover{background:var(--d-hover);}
.pp-dash .pp-pline{display:flex;align-items:center;padding:0 16px 7px;margin-top:-4px;font-size:11.5px;min-width:0;}
.pp-dash .pp-uline .pa,.pp-dash .pp-pline .pa{flex:0 1 auto;max-width:45%;min-width:0;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;font-size:11px;color:var(--d-mute);}
.pp-dash .pp-pline .pa{max-width:100%;}
.pp-dash .pp-uline .pa:hover,.pp-dash .pp-pline .pa:hover,.pp-dash .pp-uline .pa:focus-visible,.pp-dash .pp-pline .pa:focus-visible{color:var(--d-text);text-decoration:underline;}
.pp-dash .pa .k,.pp-dash .pp-pah .k{font-family:Menlo,Consolas,monospace;font-weight:700;margin-right:4px;}
.pp-dash.pp-bypa-on .pp-uline .pa,.pp-dash.pp-bypa-on .pp-pline{display:none;}
@container ppl (max-width:420px){.pp-dash .pp-pline{padding:0 12px 7px;margin-top:0;}}
.pp-dash .pp-pah{display:flex;align-items:baseline;gap:6px;padding:6px 16px 4px;font-size:12px;font-weight:700;background:#fbfcfd;border-bottom:1px solid var(--d-line2);}
.pp-dash .pp-pah a{min-width:0;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;color:inherit;}
.pp-dash .pp-pah a:hover{text-decoration:underline;}
.pp-dash .pp-pah .k{color:#3c8dbc;}
.pp-dash .pp-pah .c{color:var(--d-mute);font-weight:400;font-size:11.5px;white-space:nowrap;}
.pp-dash .pp-pah .fa{color:var(--d-mute);}
.pp-dash .pp-bypa{border:1px solid var(--d-line);background:#fff;border-radius:5px;padding:2px 9px;font:inherit;font-size:12px;cursor:pointer;color:inherit;white-space:nowrap;}
.pp-dash .pp-bypa[aria-pressed="true"]{border-color:var(--d-accent);color:var(--d-accent-d);font-weight:700;}
.pp-dash .pp-empty{padding:26px 16px;text-align:center;color:var(--d-mute);font-size:12.5px;}
.pp-dash .pp-more{padding:8px 16px;font-size:11.5px;color:var(--d-mute);background:#fbfcfd;border-top:1px solid var(--d-line2);}

/* feed ----------------------------------------------------------------- */
/* Capped and scrolled inside itself, so a long feed cannot push everything
   below it off the screen. */
.pp-dash .pp-feedbody{max-height:760px;overflow-y:auto;overscroll-behavior:contain;}
.pp-dash .pp-first .pp-first-steps{margin:0;padding:10px 16px 12px 36px;display:flex;flex-direction:column;gap:6px;font-size:13px;}
.pp-dash .pp-first .pp-first-steps li .fa{margin-right:6px;color:var(--d-mute);}
.pp-dash .pp-first .pp-first-steps li.done{color:var(--d-mute);text-decoration:line-through;}
.pp-dash .pp-first .pp-first-steps li.done .fa{color:var(--d-accent);}
.pp-dash .pp-first .pp-first-steps a{color:var(--d-accent-d);font-weight:700;}
.pp-dash .pp-empty-acts{display:flex;justify-content:center;gap:16px;margin-top:8px;}
.pp-dash .pp-empty-acts a{color:var(--d-accent-d);font-weight:700;}
.pp-dash .pp-fmore > summary{list-style:none;cursor:pointer;margin:8px 12px;padding:6px 0;text-align:center;border:1px solid var(--d-line);
    border-radius:6px;font-size:12.5px;font-weight:600;color:var(--d-ink2);}
.pp-dash .pp-fmore > summary::-webkit-details-marker{display:none;}
.pp-dash .pp-fmore > summary:hover{background:var(--d-hover);}
.pp-dash .pp-fmore[open] > summary{display:none;}
.pp-dash .pp-fday{position:sticky;top:0;background:#f4f7f9;border-bottom:1px solid var(--d-line);
    padding:5px 16px;font-size:11.5px;font-weight:700;color:var(--d-ink2);z-index:1;}
.pp-dash .pp-fd{display:flex;gap:10px;padding:8px 16px;border-bottom:1px solid var(--d-line2);align-items:flex-start;}
.pp-dash .pp-fd:last-child{border-bottom:0;}
.pp-dash .pp-fd:hover{background:var(--d-hover);}
.pp-dash .pp-fd .av{flex:none;width:26px;height:26px;border-radius:50%;color:#fff;display:flex;align-items:center;
    justify-content:center;font-size:11px;letter-spacing:-.3px;font-weight:700;position:relative;overflow:hidden;margin-top:2px;}
/* registered avatar laid over the initial */
.pp-dash .pp-fd .av .bl-avimg{position:absolute;top:0;left:0;width:100%;height:100%;border-radius:50%;object-fit:cover;background:#fff;}
.pp-dash .pp-fd .bd{flex:1 1 auto;min-width:0;}
/* Each on a line of its own: as inline spans the who/when line and the
   issue line ran together on a wide screen and broke apart on a narrow
   one, so no two entries had the same shape. */
.pp-dash .pp-fd .ln1,.pp-dash .pp-fd .ln2,.pp-dash .pp-fd .ex{display:block;}
.pp-dash .pp-fd .ln1{font-size:11.5px;color:var(--d-mute);line-height:1.5;}
.pp-dash .pp-fd .ln1 b{color:var(--d-text);}
.pp-dash .pp-fd .ln2{overflow:hidden;text-overflow:ellipsis;white-space:nowrap;font-size:12.5px;line-height:1.55;}
.pp-dash .pp-fd .ln2 .key{font-family:Menlo,Consolas,monospace;font-size:11.5px;font-weight:700;color:#3c8dbc;}
.pp-dash .pp-fd:hover .ln2{text-decoration:underline;}
.pp-dash .pp-fd .ex{font-size:11.5px;color:var(--d-mute);overflow:hidden;text-overflow:ellipsis;white-space:nowrap;}

/* Phone polish 2: the panel heads wrap instead of running off, the column captions grow
   with their words (「自分の担当」 was cut at 30px), and a subject takes two lines, not one cut short. */
@media (max-width:760px){
    .pp-dash .pp-ph{flex-wrap:wrap;row-gap:4px;padding:8px 12px;}
    .pp-dash .pp-ph .pp-ph-right{white-space:normal;}
    .pp-dash .pp-pjh{height:auto;min-height:24px;padding-top:3px;padding-bottom:3px;align-items:flex-end;}
    .pp-dash .pp-pjlist .mi{width:40px;}
    .pp-dash .pp-row .sub{white-space:normal;overflow-wrap:anywhere;display:-webkit-box;-webkit-box-orient:vertical;-webkit-line-clamp:2;}
}
/* the 未読 tab: the row as in the other tabs, and under it who, when and what changed */
.pp-dash .pp-ubar{display:flex;justify-content:flex-end;padding:5px 16px;border-bottom:1px solid var(--d-line2);background:#fbfcfd;font-size:12px;}
.pp-dash .pp-ubar a{color:var(--d-accent-d);font-weight:700;}
.pp-dash .pp-ubar a:hover{text-decoration:underline;}
.pp-dash .pp-urow{border-bottom:1px solid var(--d-line2);border-left:3px solid #3c8dbc;}
.pp-dash .pp-urow:last-child{border-bottom:0;}
.pp-dash .pp-urow .pp-row{border-bottom:0;padding-left:13px;}
.pp-dash .pp-uline{display:flex;align-items:center;gap:8px;padding:0 16px 7px 13px;margin-top:-4px;font-size:11.5px;color:var(--d-mute);min-width:0;}
.pp-dash .pp-uline .w{font-weight:700;color:var(--d-ink2);white-space:nowrap;}
.pp-dash .pp-uline .at{white-space:nowrap;}
.pp-dash .pp-uline .chg{flex:1 1 auto;min-width:0;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;color:var(--d-text);}
.pp-dash .pp-uread{margin-left:auto;flex:none;border:1px solid var(--d-line);background:#fff;border-radius:5px;padding:1px 8px;font:inherit;font-size:11px;color:var(--d-ink2);cursor:pointer;}
.pp-dash .pp-uread:hover{background:var(--d-hover);color:var(--d-accent-d);}
.pp-dash .pp-urow.done{opacity:.45;}

/* 最近の更新: 自分に関係 / すべて */
.pp-dash .pp-fseg{margin-left:auto;display:inline-flex;border:1px solid var(--d-line);border-radius:6px;overflow:hidden;font-weight:400;}
.pp-dash .pp-fseg button{border:0;background:#fff;font:inherit;font-size:11.5px;padding:2px 9px;cursor:pointer;color:var(--d-ink2);}
.pp-dash .pp-fseg button+button{border-left:1px solid var(--d-line);}
.pp-dash .pp-fseg button[aria-pressed="true"]{background:var(--d-accent);color:#fff;font-weight:700;}
.pp-dash .pp-feedbody.only-mine .pp-fd:not([data-mine]){display:none;}
.pp-dash .pp-fday[hidden]{display:none;}

/* favorite projects */
.pp-dash .pp-fav{display:flex;align-items:center;gap:8px;padding:0 16px;min-height:34px;border-bottom:1px solid var(--d-line2);}
.pp-dash .pp-fav:last-child{border-bottom:0;}
.pp-dash .pp-fav:hover{background:var(--d-hover);}
.pp-dash .pp-fav .fa-star{color:var(--d-amber);flex:none;}
.pp-dash .pp-fav .nm{flex:1 1 auto;min-width:0;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;font-weight:700;}
.pp-dash .pp-fav:hover .nm{text-decoration:underline;color:var(--d-accent-d);}
.pp-dash .pp-fav .k{flex:none;background:var(--d-chip);border-radius:3px;padding:0 6px;font-size:10.5px;font-weight:700;color:var(--d-ink2);font-family:Menlo,Consolas,monospace;}
.pp-dash .pp-fav .op,.pp-dash .pp-fav .od,.pp-dash .pp-fav .mi{flex:none;width:30px;text-align:right;font-size:12px;font-weight:700;font-variant-numeric:tabular-nums;}
.pp-dash .pp-fav .op{color:var(--d-ink2);}
.pp-dash .pp-fav .od{color:var(--d-red);}
.pp-dash .pp-fav .mi{color:var(--d-accent-d);}

/* the project panel: the short list or the whole tree */
.pp-dash .pp-pjmode{font-size:11.5px;font-weight:700;color:var(--d-accent-d);white-space:nowrap;}
.pp-dash .pp-pjmode:hover{text-decoration:underline;}

/* each panel: fold, move, hide (the buttons are put in by the script) */
.pp-dash .pp-ptools{display:inline-flex;gap:2px;margin-left:auto;}
.pp-dash .pp-ph>.pp-ph-right~.pp-ptools,.pp-dash .pp-ph>.pp-fseg~.pp-ptools{margin-left:6px;}
.pp-dash .pp-ptools button{border:0;background:none;width:22px;height:22px;border-radius:4px;padding:0;cursor:pointer;color:#b3bec7;font-size:11px;line-height:1;}
.pp-dash .pp-ptools button:hover{background:#e3ece8;color:var(--d-accent-d);}
.pp-dash .pp-panel.folded>:not(.pp-ph){display:none !important;}
.pp-dash .pp-panel.folded>.pp-ph{border-bottom:0;}
.pp-dash .pp-panel[hidden]{display:none;}
.pp-dash .pp-layoutbar{display:flex;align-items:center;flex-wrap:wrap;gap:8px;margin:-6px 0 12px;font-size:12px;color:var(--d-mute);}
.pp-dash .pp-layoutbar[hidden]{display:none;}
.pp-dash .pp-layoutbar .chips button{border:1px dashed var(--d-line);background:#fff;border-radius:12px;padding:1px 10px;font:inherit;font-size:11.5px;cursor:pointer;color:var(--d-ink2);margin-right:4px;}
.pp-dash .pp-layoutbar .chips button:hover{border-style:solid;color:var(--d-accent-d);}
.pp-dash .pp-layoutbar a{color:var(--d-accent-d);font-weight:700;}
@media (max-width:760px){
    /* one column on a phone: fold and hide stay, the moving is for the wide screen */
    .pp-dash .pp-ptools button{width:36px;height:36px;}
    .pp-dash .pp-ptools [data-ptool="up"],.pp-dash .pp-ptools [data-ptool="down"]{display:none;}
    .pp-dash .pp-uread{min-height:32px;}
    .pp-dash .pp-fseg button{min-height:32px;}
}
</style>

<div class="pp-dash">
    @include(PortalDefinition::view('_topbar'))
    <div class="pp-dtop">
        {{-- M10: the first three steps, for someone who may make projects
             and has not got far yet. Closed for good with もう出さない
             (kept per browser). --}}
        @php
            $fsProject = count($projects) > 0;
            $fsIssue = collect($projects)->contains(function ($p) { return intval($p['open'] ?? 0) + intval($p['done'] ?? 0) > 0; });
            $fsFirst = $fsProject ? $projects[array_key_first($projects)] : null;
        @endphp
        @if(!empty($create['can']) && !($fsProject && $fsIssue))
        <section class="pp-panel pp-first" id="pp-first" hidden>
            <div class="pp-ph"><i class="fa fa-flag-o"></i> {{ PortalDefinition::trans('first_steps') }}
                <span class="pp-ph-right"><a href="javascript:void(0);" id="pp-first-hide">{{ PortalDefinition::trans('fs_hide') }}</a></span></div>
            <ol class="pp-first-steps">
                <li class="{{ $fsProject ? 'done' : '' }}"><i class="fa {{ $fsProject ? 'fa-check-circle' : 'fa-circle-o' }}"></i>
                    @if($fsProject){{ PortalDefinition::trans('fs_new_project') }}@else<a href="javascript:void(0);" class="pp-first-newpj">{{ PortalDefinition::trans('fs_new_project') }}</a>@endif</li>
                <li><i class="fa fa-circle-o"></i>
                    @if($fsFirst)<a href="{{ $fsFirst['url'] }}#settings">{{ PortalDefinition::trans('fs_invite') }}</a>@else{{ PortalDefinition::trans('fs_invite') }}@endif</li>
                <li class="{{ $fsIssue ? 'done' : '' }}"><i class="fa {{ $fsIssue ? 'fa-check-circle' : 'fa-circle-o' }}"></i>
                    @if($fsFirst && !$fsIssue)<a href="{{ $fsFirst['url'] }}#new">{{ PortalDefinition::trans('fs_first_issue') }}</a>@else{{ PortalDefinition::trans('fs_first_issue') }}@endif</li>
            </ol>
        </section>
        @endif

    </div>
    {{-- What needs attention. Clicking a card opens the tab behind it. --}}
    <div class="pp-kpi">
        @foreach([
            ['unread', 'unread', 'k-unread'],
            ['assigned', 'open', 'k-open'],
            ['overdue', 'overdue', 'k-overdue'],
            ['soon', 'soon', 'k-soon'],
            ['closed', 'closed', 'k-closed'],
        ] as $card)
        <button type="button" class="{{ $card[2] }}" data-goto="{{ $card[0] }}">
            <span class="n" @if($card[0] === 'unread') id="pp-kpi-unread" @endif>{{ $kpi[$card[1]] }}</span>
            <span class="l">{{ $t('kpi_' . $card[1]) }}</span>
            <span class="h">{{ $t('kpi_hint_' . $card[1]) }}</span>
        </button>
        @endforeach
    </div>
    {{-- The panels can be folded, moved and hidden (kept per person in this browser); what was
         hidden comes back from here. --}}
    <div class="pp-layoutbar" id="pp-layoutbar" hidden>
        <span class="lb"><i class="fa fa-th-large"></i> {{ $t('panel_hidden') }}:</span>
        <span class="chips" id="pp-layout-hidden"></span>
        <a href="javascript:void(0);" id="pp-layout-reset">{{ $t('panels_reset') }}</a>
    </div>
    <div class="pp-wrap">
        <div class="pp-left" data-pcol="left">
            <section class="pp-panel" data-panel="mine">
                <div class="pp-ph"><i class="fa fa-user-circle-o"></i> {{ $t('mine') }}
                    <span class="pp-ph-right">
                        {{-- 「親ごと」: the rows of each parent issue together (kept per person in this browser) --}}
                        <button type="button" class="pp-bypa" id="pp-bypa" aria-pressed="false" title="{{ PortalDefinition::trans('all.by_parent_help') }}"
                                data-none="{{ PortalDefinition::trans('all.no_parent') }}" data-parent="{{ PortalDefinition::trans('all.parent') }}"><i class="fa fa-sitemap"></i> {{ PortalDefinition::trans('all.by_parent') }}</button>
                        <a href="{{ PortalDefinition::url('issues') }}" style="margin-left:12px;"><i class="fa fa-list-ul"></i> {{ PortalDefinition::trans('all.link') }}</a>
                        <a href="{{ PortalDefinition::url('issues', 'assignees') }}" style="margin-left:12px;"><i class="fa fa-users"></i> {{ PortalDefinition::trans('asg.link') }}</a>
                        <a href="{{ PortalDefinition::url('issues') }}?fav=1" style="margin-left:12px;"><i class="fa fa-bookmark"></i> {{ PortalDefinition::trans('all.fav_link') }}</a>
                        {{-- every project in one gantt (Exment 7.3, exment#2298) --}}
                        @if(\App\Plugins\ExmentPM\PmPortalController::allGanttSupported())
                        <a href="{{ PortalDefinition::url('issues', 'gantt') }}" style="margin-left:12px;"><i class="fa fa-align-left"></i> {{ PortalDefinition::trans('ag_link') }}</a>
                        @endif</span>
                </div>
                <div class="pp-tabs" role="tablist">
                    @foreach($tabList as $key => $label)
                    <button type="button" role="tab" data-tab="{{ $key }}"
                            aria-selected="{{ $key === $firstTab ? 'true' : 'false' }}">{{ $label }}<span class="c" @if($key === 'unread') id="pp-unread-count" @endif>{{ $key === 'unread' ? $kpi['unread'] : count($tabs[$key]) }}</span></button>
                    @endforeach
                    {{-- Filled from localStorage: what this browser looked at
                         lately, so the server neither knows nor cares. --}}
                    <button type="button" role="tab" data-tab="recent"
                            aria-selected="false">{{ $t('tab_recent') }}<span class="c" id="pp-recent-count">0</span></button>
                </div>
                @foreach($tabList as $key => $label)
                <div data-body="{{ $key }}" @if($key !== $firstTab) hidden @endif>
                    @if($key === 'unread' && count($tabs[$key]) > 0)
                    <div class="pp-ubar"><a href="javascript:void(0);" id="pp-unread-all"><i class="fa fa-check"></i> {{ $t('read_all') }}</a></div>
                    @endif
                    @forelse($tabs[$key] as $row)
                    @php $pa = $row['pa'] ?? null; @endphp
                    @if($key === 'unread')
                    <div class="pp-urow" data-id="{{ $row['id'] }}" data-read="{{ $row['read_url'] }}" data-reads="{{ $row['reads_url'] }}">
                    @elseif($pa)
                    {{-- a row with a parent issue: the row, then the parent on a line of its own under it --}}
                    <div class="pp-prow">
                    @endif
                    <a class="pp-row" href="{{ $row['url'] }}" @if($pa) data-pa-id="{{ $pa['id'] }}" data-pa-k="{{ $pa['k'] }}" data-pa-s="{{ $pa['s'] }}" data-pa-u="{{ $pa['u'] }}" @endif>
                        <span class="pj" title="{{ $row['project'] }}">{{ $row['project'] }}</span>
                        <span class="key" title="{{ $row['key'] }}">{{ $row['key'] }}</span>
                        <span class="sub" title="{{ $row['subject'] }}">{{ $row['subject'] }}</span>
                        {{-- slots, filled or not, so the columns hold --}}
                        <span class="prs">@if($row['priority'])<span class="pr" style="background:{{ $row['priority']['c'] }}">{{ $row['priority']['l'] }}</span>@endif</span>
                        <span class="sts">@if($row['status'])<span class="st" style="background:{{ $row['status']['c'] }}">{{ $row['status']['l'] }}</span>@endif</span>
                        <span class="due {{ $row['late'] ? 'late' : ($row['soon'] ? 'soon' : '') }}">{{ $row['due_label'] }}</span>
                    </a>
                    @if($key === 'unread' || $pa)
                        {{-- the second line, small and grey: first the parent issue (its key and subject, a
                             link to it), so the subject above starts at one place in every row; then, in 未読,
                             what happened since the last visit: who, when, what --}}
                        <div class="{{ $key === 'unread' ? 'pp-uline' : 'pp-pline' }}">
                            @if($pa)<a class="pa" href="{{ $pa['u'] }}" data-pp-aside data-pp-subject="{{ $pa['s'] }}" title="{{ PortalDefinition::trans('all.parent') }}: {{ $pa['k'] }} {{ $pa['s'] }}"><span class="pp-sr">{{ PortalDefinition::trans('all.parent') }}: </span><i class="fa fa-level-up" aria-hidden="true"></i> <span class="k">{{ $pa['k'] }}</span>{{ $pa['s'] }}</a>@endif
                            @if($key === 'unread')
                            <span class="w">{{ $row['who'] }}</span><span class="at">{{ $row['at'] }}</span>
                            @if($row['chg'] !== '')<span class="chg" title="{{ $row['chg'] }}">{{ $row['chg'] }}</span>@endif
                            <button type="button" class="pp-uread" title="{{ $t('read_one') }}"><i class="fa fa-check"></i> {{ $t('read_one') }}</button>
                            @endif
                        </div>
                    </div>
                    @endif
                    @empty
                    <div class="pp-empty">{{ $t('empty_' . $key) }}</div>
                    @endforelse
                    @if(count($tabs[$key]) >= $dashboard['limit'])
                    <div class="pp-more"><i class="fa fa-ellipsis-h"></i> {{ $t('more') }}</div>
                    @endif
                </div>
                @endforeach
                <div data-body="recent" hidden>
                    <div class="pp-empty">{{ $t('empty_recent') }}</div>
                </div>
            </section>

            {{-- The projects. Short by default: the favorites and the ones opened lately
                 (「すべてのプロジェクト」 opens the whole tree). The launch menu is behind "…". --}}
            <section class="pp-panel pp-pjpanel" data-panel="projects">
                <div class="pp-ph">
                    <i class="fa fa-folder-open-o"></i> {{ $t('projects') }}
                    @if(count($projects) > 0)
                    <span class="pp-ph-n">{{ count($projects) }}</span>
                    {{-- the short list or the whole tree (kept per person, in this browser) --}}
                    <a href="javascript:void(0);" class="pp-pjmode" id="pp-pjmode" hidden
                       data-all="{{ $t('pj_show_all') }} ({{ count($projects) }})" data-short="{{ $t('pj_show_short') }}"></a>
                    @endif
                    {{-- fold the project tree --}}
                    <span class="pp-dfold" id="pp-dfold" hidden>
                        <a href="javascript:void(0);" id="pp-dfold-open">{{ PortalDefinition::trans('pj_open_all') }}</a> /
                        <a href="javascript:void(0);" id="pp-dfold-close">{{ PortalDefinition::trans('pj_close_all') }}</a>
                    </span>
                    @if($create['can'] || $archived_count > 0)
                    <span class="pp-ph-right">
                        @if($create['can'])
                        <a href="javascript:void(0);" id="pp-newpj-open">
                            <i class="fa fa-plus"></i> {{ PortalDefinition::trans('newpj.title') }}
                        </a>
                        @endif
                        @if($archived_count > 0)
                        <a href="{{ $toggle_url }}" @if($create['can']) style="margin-left:14px;" @endif>
                            <i class="fa {{ $show_archived ? 'fa-eye-slash' : 'fa-archive' }}"></i>
                            {{ $show_archived
                                ? PortalDefinition::trans('hide_archived')
                                : PortalDefinition::trans('show_archived', $archived_count) }}
                        </a>
                        @endif
                    </span>
                    @endif
                </div>
                <div class="pp-empty" id="pp-pjshort-empty" hidden>{{ $t('pj_short_empty') }}</div>
                <div class="pp-pjlist">
                @if(count($projects) > 0)
                {{-- Caption row: the same cells as a project row, so each word
                     stands over its column at every width. --}}
                <div class="pp-pjh">
                    <span class="sp"></span>
                    <span class="cd"></span>
                    <span class="ps"></span>
                    {{-- S12: what each number counts, on hover --}}
                    <span class="pg" title="{{ PortalDefinition::trans('dash_help_progress') }}">{{ $t('progress') }}</span>
                    <span class="op" title="{{ PortalDefinition::trans('dash_help_open') }}">{{ $colLabel('card_open') }}</span>
                    <span class="od" title="{{ PortalDefinition::trans('dash_help_overdue') }}">{{ $colLabel('card_overdue') }}</span>
                    <span class="mi" title="{{ PortalDefinition::trans('dash_help_mine') }}">{{ $colLabel('card_mine') }}</span>
                    <span class="mo"></span>
                </div>
                @endif
                @forelse($projects as $project)
                <div class="pp-pj {{ $project['archived'] ? 'arch' : '' }} {{ !empty($project['depth']) ? 'kid' : '' }}"
                     id="pp-dpj-{{ $project['id'] }}"
                     data-id="{{ $project['id'] }}" data-parent="{{ $project['parent_id'] ?? '' }}" data-depth="{{ intval($project['depth'] ?? 0) }}"
                     @if(!empty($reorder_url)) draggable="true" title="{{ PortalDefinition::trans('drag_sort') }}" @endif
                     @if(!empty($project['depth'])) style="padding-left:{{ 14 + 22 * min(intval($project['depth']), 4) }}px" @endif>
                    <span class="pp-dtgl-slot"></span>
                    <button type="button" class="pp-star" data-star="{{ $project['id'] }}"
                            data-url="{{ $project['star_url'] }}"
                            aria-pressed="{{ $project['starred'] ? 'true' : 'false' }}"
                            title="{{ $project['starred'] ? $t('star_on') : $t('star_off') }}">
                        <i class="fa {{ $project['starred'] ? 'fa-star' : 'fa-star-o' }}"></i>
                    </button>
                    <div class="pp-pj-l1">
                        <a class="pp-pj-name" href="{{ $project['url'] }}" title="{{ $project['name'] }}">{{ $project['name'] }}</a>
                        @if($project['archived'])
                        <span class="ar">{{ PortalDefinition::trans('archived_tag') }}</span>
                        @endif
                        @if($project['parent'] && empty($project['depth']))
                        {{-- nested rows show their parent by position; only an
                             orphan whose parent is not listed keeps the hint --}}
                        <span class="pp-pj-up"><i class="fa fa-level-up fa-rotate-90"></i> {{ $project['parent'] }}</span>
                        @endif
                    </div>
                    {{-- Fixed columns. An empty cell still takes its width, so
                         a project without a key or a state does not pull the
                         cells after it out of line. --}}
                    <span class="cd">@if($project['key'] !== '')<span class="k" title="{{ $project['key'] }}">{{ $project['key'] }}</span>@endif</span>
                    <span class="ps">@if($project['status'])<span class="pill" style="background:{{ $project['status']['c'] }}" title="{{ $project['status']['l'] }}">{{ $project['status']['l'] }}</span>@endif</span>
                    <span class="pg" title="{{ $t('progress') }} {{ $project['progress'] }}%">
                        <span class="pj-bar"><i style="width:{{ $project['progress'] }}%"></i></span>
                        <span class="pc">{{ $project['progress'] }}%</span>
                    </span>
                    <span class="op {{ $project['open'] > 0 ? '' : 'z' }}" title="{{ $t('card_open', ['count' => $project['open']]) }}">{{ $project['open'] }}</span>
                    <span class="od" @if($project['overdue'] > 0) title="{{ $t('card_overdue', ['count' => $project['overdue']]) }}" @endif>{{ $project['overdue'] > 0 ? $project['overdue'] : '' }}</span>
                    <span class="mi" @if($project['mine'] > 0) title="{{ $t('card_mine', ['count' => $project['mine']]) }}" @endif>{{ $project['mine'] > 0 ? $project['mine'] : '' }}</span>
                    <button type="button" class="pp-pj-more mo" aria-haspopup="true" aria-expanded="false"
                            title="{{ PortalDefinition::trans('menu_open') }}" aria-label="{{ PortalDefinition::trans('menu_open') }}"><i class="fa fa-ellipsis-h"></i></button>
                    <div class="pp-launch" hidden>
                        @foreach($launch as $item)
                        @if($item[0] !== 'new' || !empty($project['can_add']))
                        <a href="{{ $project['url'] }}#{{ $item[0] }}"><i class="fa {{ $item[2] }}"></i>{{ $item[1] }}</a>
                        @endif
                        @endforeach
                        @if(!empty($project['can_edit']))
                        <div class="sep"></div>
                        <a href="{{ $project['url'] }}#settings"><i class="fa fa-cog"></i>{{ PortalDefinition::trans('tab_settings') }}</a>
                        @endif
                    </div>
                </div>
                @empty
                <div class="pp-empty">{{ PortalDefinition::trans('empty_projects') }}
                    <div class="pp-empty-acts">
                        @if($create['can'])<a href="javascript:void(0);" class="pp-first-newpj"><i class="fa fa-plus"></i> {{ PortalDefinition::trans('fs_new_project') }}</a>@endif
                        <a href="{{ \App\Plugins\ExmentPM\ManualLink::url() }}" target="_blank" rel="noopener"><i class="fa fa-question-circle"></i> {{ PortalDefinition::trans('fs_manual') }}</a>
                    </div>
                </div>
                @endforelse
                </div>
            </section>

        </div>

        <div class="pp-right" data-pcol="right">
            <section class="pp-panel" data-panel="feed">
                <div class="pp-ph"><i class="fa fa-clock-o"></i> {{ $t('feed') }}
                    <span class="pp-fseg" role="group">
                        <button type="button" data-feed="mine" aria-pressed="false">{{ $t('feed_mine') }}</button><button type="button" data-feed="all" aria-pressed="true">{{ $t('feed_all') }}</button>
                    </span>
                </div>
                <div class="pp-feedbody">
                @php $lastDay = null; @endphp
                @forelse($dashboard['feed'] as $entry)
                {{-- S15: ten first, the rest behind もっと見る --}}
                @if($loop->index === 10)
                <details class="pp-fmore"><summary>{{ PortalDefinition::trans('feed_more') }} ({{ count($dashboard['feed']) - 10 }})</summary>
                @endif
                @if($entry['day'] !== '' && $entry['day'] !== $lastDay)
                <div class="pp-fday">{{ $entry['day'] }}</div>
                @php $lastDay = $entry['day']; @endphp
                @endif
                <a class="pp-fd" href="{{ $entry['url'] }}" data-pp-subject="{{ $entry['label'] }}" @if(!empty($entry['mine'])) data-mine="1" @endif>
                    <span class="av" style="background:{{ $entry['who']['c'] }}">{{ $entry['who']['i'] }}@if(!empty($entry['who']['a']))<img class="bl-avimg" src="{{ $entry['who']['a'] }}" alt="" loading="lazy" onerror="this.remove()">@endif</span>
                    <span class="bd">
                        <span class="ln1"><b>{{ $entry['who']['n'] }}</b>{{ $t('feed_' . $entry['tp']) }} · {{ $entry['at'] }} · {{ $entry['project'] }}</span>
                        <span class="ln2"><span class="key">{{ $entry['key'] }}</span> {{ $entry['label'] }}</span>
                        @if($entry['extra'] !== '')
                        <span class="ex">{{ $entry['extra'] }}</span>
                        @endif
                    </span>
                </a>
                @empty
                <div class="pp-empty">{{ $t('feed_empty') }}</div>
                @endforelse
                @if(count($dashboard['feed']) > 10)
                </details>
                @endif
                <div class="pp-empty" id="pp-feed-none" hidden>{{ $t('feed_empty') }}</div>
                </div>
            </section>

            <section class="pp-panel" data-panel="fav">
                <div class="pp-ph"><i class="fa fa-star"></i> {{ $t('fav_projects') }}</div>
                @php $favs = array_values(array_filter($projects, function ($p) { return !empty($p['starred']); })); @endphp
                <div class="pp-favlist" id="pp-favlist">
                    @foreach($favs as $project)
                    <a class="pp-fav" href="{{ $project['url'] }}" data-id="{{ $project['id'] }}">
                        <i class="fa fa-star"></i>
                        <span class="nm" title="{{ $project['name'] }}">{{ $project['name'] }}</span>
                        @if($project['key'] !== '')<span class="k">{{ $project['key'] }}</span>@endif
                        <span class="op" title="{{ $t('card_open', ['count' => $project['open']]) }}">{{ $project['open'] }}</span>
                        <span class="od" @if($project['overdue'] > 0) title="{{ $t('card_overdue', ['count' => $project['overdue']]) }}" @endif>{{ $project['overdue'] > 0 ? $project['overdue'] : '' }}</span>
                        <span class="mi" @if($project['mine'] > 0) title="{{ $t('card_mine', ['count' => $project['mine']]) }}" @endif>{{ $project['mine'] > 0 ? $project['mine'] : '' }}</span>
                    </a>
                    @endforeach
                </div>
                <div class="pp-empty" id="pp-fav-none" @if(count($favs) > 0) hidden @endif>{{ $t('fav_empty') }}</div>
            </section>
        </div>
    </div>

    @if($create['can'])
    @php
        $npj = function ($key, $args = []) {
            return PortalDefinition::trans('newpj.' . $key, $args);
        };
    @endphp
    {{-- Backlog's add-project form: a name and a key, nothing else in the
         way. Opens from the panel's ＋, the top bar entry, or #new-project. --}}
    <style>
    .pp-npj-back{position:fixed;inset:0;background:rgba(30,40,48,.45);z-index:1040;}
    .pp-npj-panel{position:fixed;left:50%;top:16vh;transform:translateX(-50%);width:min(440px,92vw);
        background:#fff;border-radius:8px;box-shadow:0 14px 44px rgba(20,30,40,.3);z-index:1041;overflow:hidden;}
    .pp-npj-head{display:flex;align-items:center;gap:8px;padding:13px 18px;font-weight:700;font-size:14px;
        border-bottom:1px solid var(--d-line);background:#fbfcfd;}
    .pp-npj-x{margin-left:auto;cursor:pointer;color:var(--d-mute);font-size:15px;padding:2px 5px;}
    .pp-npj-x:hover{color:var(--d-text);}
    .pp-npj-body{padding:16px 18px 18px;display:flex;flex-direction:column;gap:12px;}
    .pp-npj-body label{display:flex;flex-direction:column;gap:5px;font-weight:700;font-size:12.5px;margin:0;}
    .pp-npj-body label .req{color:var(--d-red);font-weight:400;}
    .pp-npj-body input,.pp-npj-body select{border:1px solid var(--d-line);border-radius:5px;padding:8px 10px;
        font-size:13px;font-weight:400;width:100%;background:#fff;color:var(--d-text);}
    .pp-npj-body input:focus,.pp-npj-body select:focus{outline:none;border-color:var(--d-accent);
        box-shadow:0 0 0 2px rgba(76,174,147,.18);}
    .pp-npj-hint{color:var(--d-mute);font-size:11.5px;font-weight:400;}
    .pp-npj-err{color:var(--d-red);font-size:11.5px;font-weight:400;display:none;white-space:pre-line;}
    .pp-npj-err.on{display:block;}
    .pp-npj-foot{display:flex;justify-content:flex-end;gap:8px;margin-top:2px;}
    .pp-npj-foot button{border-radius:5px;padding:8px 16px;font-size:13px;cursor:pointer;border:1px solid var(--d-line);background:#fff;color:var(--d-text);}
    .pp-npj-foot .main{background:var(--d-accent);border-color:var(--d-accent);color:#fff;font-weight:700;}
    .pp-npj-foot .main:disabled{opacity:.6;cursor:default;}
    </style>
    <div class="pp-npj" id="pp-npj" hidden>
        <div class="pp-npj-back"></div>
        <div class="pp-npj-panel" role="dialog" aria-modal="true" aria-labelledby="pp-npj-title">
            <div class="pp-npj-head">
                <i class="fa fa-folder-open-o"></i><span id="pp-npj-title">{{ $npj('title') }}</span>
                <span class="pp-npj-x" role="button" tabindex="0" aria-label="{{ $npj('cancel') }}"><i class="fa fa-times"></i></span>
            </div>
            <form class="pp-npj-body" id="pp-npj-form" autocomplete="off">
                <label>{{ $npj('name') }} <span class="req">*</span>
                    <input id="pp-npj-name" data-col="{{ $create['name_col'] }}" placeholder="{{ $npj('name_ph') }}">
                </label>
                <div class="pp-npj-err" data-err="{{ $create['name_col'] }}"></div>
                <label>{{ $npj('key') }} <span class="req">*</span>
                    <input id="pp-npj-key" data-col="{{ $create['key_col'] }}" placeholder="{{ $npj('key_ph') }}"
                           maxlength="{{ $create['code_max'] }}" style="text-transform:uppercase;">
                </label>
                <div class="pp-npj-hint">{{ $npj('key_help', ['max' => $create['code_max']]) }}</div>
                <div class="pp-npj-err" data-err="{{ $create['key_col'] }}"></div>
                @if($create['parent_col'])
                <label>{{ $npj('parent') }}
                    <select id="pp-npj-parent" data-col="{{ $create['parent_col'] }}">
                        <option value="">{{ $npj('parent_none') }}</option>
                        @foreach($projects as $project)
                        @if(!$project['archived'])
                        <option value="{{ $project['id'] }}">{{ $project['name'] }}</option>
                        @endif
                        @endforeach
                    </select>
                </label>
                <div class="pp-npj-err" data-err="{{ $create['parent_col'] }}"></div>
                @endif
                <div class="pp-npj-err" data-err="_top"></div>
                <div class="pp-npj-foot">
                    <button type="button" class="sub" id="pp-npj-cancel">{{ $npj('cancel') }}</button>
                    <button type="submit" class="main" id="pp-npj-submit">{{ $npj('create') }}</button>
                </div>
            </form>
        </div>
    </div>
    @endif
</div>

<script>
(function () {
    var root = document.querySelector('.pp-dash');
    if (!root) { return; }
    var ME = @json($meId);
    // How this person arranged the dashboard (panels, the feed switch, the project list), kept
    // in this browser per person: nothing is asked of the server for it.
    var PREFS = (function () {
        var key = 'pp_dash.u' + String(ME);
        var data = {};
        try { data = JSON.parse(localStorage.getItem(key) || '{}') || {}; } catch (e) { data = {}; }
        if (typeof data !== 'object' || Array.isArray(data)) { data = {}; }
        return {
            get: function (k) { return data[k]; },
            set: function (k, v) {
                if (v === undefined || v === null) { delete data[k]; } else { data[k] = v; }
                try { localStorage.setItem(key, JSON.stringify(data)); } catch (e) { /* full or blocked */ }
            },
            clear: function () { data = {}; try { localStorage.removeItem(key); } catch (e) { /* none */ } }
        };
    })();

    // ---- project tree: fold (▼/▶, すべて開く・閉じる, double-click) and
    //      drag & drop order for administrators ----------
    (function () {
        var rows = function () { return root.querySelectorAll('.pp-pj[data-id]'); };
        var KEY = 'pmportal.dpjfold';
        var fold = {};
        try {
            var s = JSON.parse(localStorage.getItem(KEY) || '[]');
            if (Array.isArray(s)) { s.forEach(function (id) { fold[String(id)] = true; }); }
        } catch (e) { /* ignore */ }
        function save() { try { localStorage.setItem(KEY, JSON.stringify(Object.keys(fold))); } catch (e) { /* ignore */ } }
        var FOLD_T = {!! json_encode([PortalDefinition::trans('fold_open'), PortalDefinition::trans('fold_close')], JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT) !!};
        function paint(b) {
            var shut = !!fold[b.getAttribute('data-tgl')];
            b.textContent = shut ? '▶' : '▼';
            b.title = shut ? FOLD_T[0] : FOLD_T[1];
            b.setAttribute('aria-expanded', shut ? 'false' : 'true');
        }
        // The short list: the favorites and the projects opened lately (the portal keeps their
        // ids, pp_recent_pj, and the issues opened, pp_recent), flat; or the whole tree.
        var SHORT = { on: PREFS.get('pjAll') !== true, ids: {} };
        (function () {
            rows().forEach(function (r) {
                var star = r.querySelector('.pp-star');
                if (star && star.getAttribute('aria-pressed') === 'true') { SHORT.ids[r.getAttribute('data-id')] = true; }
            });
            var me = String(ME);
            var read = function (key) {
                try { var v = JSON.parse(localStorage.getItem(key) || '[]'); return Array.isArray(v) ? v : []; } catch (e) { return []; }
            };
            read('pp_recent_pj.u' + me).slice(0, 8).forEach(function (id) { SHORT.ids[String(id)] = true; });
            // the issues opened lately name their project by its address
            var paths = {};
            read('pp_recent.u' + me).slice(0, 20).forEach(function (e) {
                if (e && e.u) { paths[String(e.u).split('#')[0].replace(/\/+$/, '')] = true; }
            });
            rows().forEach(function (r) {
                var a = r.querySelector('.pp-pj-name');
                var href = a ? String(a.getAttribute('href') || '').replace(/^https?:\/\/[^\/]+/, '').split('#')[0].replace(/\/+$/, '') : '';
                if (href && paths[href]) { SHORT.ids[r.getAttribute('data-id')] = true; }
            });
        })();
        function shortPaint() {
            var mode = document.getElementById('pp-pjmode');
            var any = Object.keys(SHORT.ids).length > 0;
            // nothing to put in the short list: the whole tree, as before
            var on = SHORT.on && any;
            if (mode) {
                mode.hidden = !any;
                mode.textContent = on ? mode.getAttribute('data-all') : mode.getAttribute('data-short');
            }
            var ctl = document.getElementById('pp-dfold');
            if (ctl && on) { ctl.hidden = true; }
            return on;
        }
        function apply() {
            var cut = -1;
            if (shortPaint()) {
                rows().forEach(function (r) {
                    r.hidden = !SHORT.ids[r.getAttribute('data-id')];
                    r.style.paddingLeft = r.hidden ? '' : '14px';
                });
                return;
            }
            rows().forEach(function (r) {
                var dd = Number(r.getAttribute('data-depth') || 0);
                r.style.paddingLeft = dd > 0 ? (14 + 22 * Math.min(dd, 4)) + 'px' : '';
            });
            rows().forEach(function (r) {
                var d = Number(r.getAttribute('data-depth') || 0);
                if (cut >= 0 && d > cut) { r.hidden = true; return; }
                r.hidden = false;
                cut = (r.getAttribute('data-kids') && fold[r.getAttribute('data-id')]) ? d : -1;
            });
        }
        function build() {
            var kids = {}, any = false;
            rows().forEach(function (r) {
                var p = r.getAttribute('data-parent');
                if (p && Number(r.getAttribute('data-depth') || 0) > 0) { kids[p] = (kids[p] || 0) + 1; }
            });
            rows().forEach(function (r) {
                var id = r.getAttribute('data-id'), slot = r.querySelector('.pp-dtgl-slot');
                if (!slot) { return; }
                slot.textContent = '';
                if (!kids[id]) { r.removeAttribute('data-kids'); return; }
                any = true;
                r.setAttribute('data-kids', String(kids[id]));
                var b = document.createElement('button');
                b.type = 'button';
                b.className = 'pp-dtgl';
                b.setAttribute('data-tgl', id);
                paint(b);
                slot.appendChild(b);
            });
            var ctl = document.getElementById('pp-dfold');
            if (ctl) { ctl.hidden = !any; }
            apply();
            var mode = document.getElementById('pp-pjmode');
            if (mode) {
                mode.addEventListener('click', function (ev) {
                    ev.preventDefault();
                    SHORT.on = !SHORT.on;
                    PREFS.set('pjAll', !SHORT.on);
                    if (ctl) { ctl.hidden = !any; }
                    apply();
                });
            }
        }
        function all(close) {
            fold = {};
            if (close) { rows().forEach(function (r) { if (r.getAttribute('data-kids')) { fold[r.getAttribute('data-id')] = true; } }); }
            save();
            root.querySelectorAll('.pp-dtgl').forEach(paint);
            apply();
        }
        root.addEventListener('click', function (ev) {
            var b = ev.target.closest('.pp-dtgl');
            if (!b) { return; }
            ev.preventDefault();
            ev.stopPropagation();
            var id = b.getAttribute('data-tgl');
            if (fold[id]) { delete fold[id]; } else { fold[id] = true; }
            save(); paint(b); apply();
        });
        root.addEventListener('dblclick', function (ev) {
            var b = ev.target.closest('.pp-dtgl');
            if (!b) { return; }
            ev.preventDefault();
            ev.stopPropagation();
            all(!fold[b.getAttribute('data-tgl')]);
        });
        // ---- one line per project: the whole line opens
        //      the project, and the launch links live in a menu behind the
        //      row's "…" button instead of replacing the numbers on hover.
        function closeLaunch(focusBack) {
            root.querySelectorAll('.pp-pj.open').forEach(function (r) {
                r.classList.remove('open');
                var m = r.querySelector('.pp-launch'), b = r.querySelector('.pp-pj-more');
                if (m) { m.hidden = true; m.classList.remove('up'); }
                if (b) { b.setAttribute('aria-expanded', 'false'); if (focusBack) { b.focus(); } }
            });
        }
        root.addEventListener('click', function (ev) {
            var more = ev.target.closest('.pp-pj-more');
            if (more) {
                ev.preventDefault();
                var row = more.closest('.pp-pj'), menu = row.querySelector('.pp-launch');
                var was = row.classList.contains('open');
                closeLaunch(false);
                if (was || !menu) { return; }
                row.classList.add('open');
                more.setAttribute('aria-expanded', 'true');
                menu.hidden = false;
                // opens upward when it would run off the bottom of the window
                if (menu.getBoundingClientRect().bottom > window.innerHeight - 8
                    && row.getBoundingClientRect().top > menu.offsetHeight + 8) { menu.classList.add('up'); }
                return;
            }
            var line = ev.target.closest('.pp-pj[data-id]');
            if (!line || ev.target.closest('a,button,input,select,.pp-launch')) { return; }
            var name = line.querySelector('.pp-pj-name');
            if (name) { name.click(); }
        });
        // Bound on document, which outlives this page under pjax: each
        // handler retires itself once its dashboard is gone.
        document.addEventListener('click', function onDoc(ev) {
            if (!document.body.contains(root)) { document.removeEventListener('click', onDoc); return; }
            if (!ev.target.closest('.pp-pj-more') && !ev.target.closest('.pp-launch')) { closeLaunch(false); }
        });
        document.addEventListener('keydown', function onEsc(ev) {
            if (!document.body.contains(root)) { document.removeEventListener('keydown', onEsc); return; }
            if ((ev.key === 'Escape' && !ev.isComposing && ev.keyCode !== 229) && root.querySelector('.pp-pj.open')) { closeLaunch(true); }
        });

        var o = document.getElementById('pp-dfold-open'), c = document.getElementById('pp-dfold-close');
        if (o) { o.addEventListener('click', function (ev) { ev.preventDefault(); all(false); }); }
        if (c) { c.addEventListener('click', function (ev) { ev.preventDefault(); all(true); }); }

        // drag & drop among siblings; the subtree moves along
        var reorderUrl = @json($reorder_url ?? '');
        var drag = null;
        function subtree(r) {
            var out = [r], d = Number(r.getAttribute('data-depth') || 0), n = r.nextElementSibling;
            while (n && n.classList.contains('pp-pj') && Number(n.getAttribute('data-depth') || 0) > d) { out.push(n); n = n.nextElementSibling; }
            return out;
        }
        if (reorderUrl) {
            rows().forEach(function (r) {
                r.addEventListener('dragstart', function (ev) {
                    drag = r; r.classList.add('dragging');
                    try { ev.dataTransfer.effectAllowed = 'move'; ev.dataTransfer.setData('text/plain', r.getAttribute('data-id')); } catch (e) { /* ignore */ }
                });
                r.addEventListener('dragend', function () {
                    r.classList.remove('dragging');
                    root.querySelectorAll('.drop-before,.drop-after').forEach(function (x) { x.classList.remove('drop-before', 'drop-after'); });
                    drag = null;
                });
                r.addEventListener('dragover', function (ev) {
                    if (!drag || drag === r || drag.getAttribute('data-parent') !== r.getAttribute('data-parent')) { return; }
                    ev.preventDefault();
                    var box = r.getBoundingClientRect(), after = ev.clientY > box.top + box.height / 2;
                    r.classList.toggle('drop-after', after);
                    r.classList.toggle('drop-before', !after);
                });
                r.addEventListener('dragleave', function () { r.classList.remove('drop-before', 'drop-after'); });
                r.addEventListener('drop', function (ev) {
                    if (!drag || drag === r || drag.getAttribute('data-parent') !== r.getAttribute('data-parent')) { return; }
                    ev.preventDefault();
                    var after = r.classList.contains('drop-after');
                    r.classList.remove('drop-before', 'drop-after');
                    var moving = subtree(drag), anchor = after ? subtree(r) : [r];
                    var ref = after ? anchor[anchor.length - 1].nextElementSibling : anchor[0];
                    var parent = r.parentNode;
                    moving.forEach(function (m) { parent.insertBefore(m, ref); });
                    var pid = drag.getAttribute('data-parent'), ids = [];
                    rows().forEach(function (x) { if (x.getAttribute('data-parent') === pid) { ids.push(Number(x.getAttribute('data-id'))); } });
                    var token = document.querySelector('meta[name="csrf-token"]');
                    fetch(reorderUrl, {
                        method: 'POST', credentials: 'same-origin',
                        headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': token ? token.getAttribute('content') : '', 'X-Requested-With': 'XMLHttpRequest' },
                        body: JSON.stringify({ ids: ids })
                    }).then(function (res) { if (!res.ok) { throw new Error(res.status); } })
                      .catch(function () { location.reload(); });
                });
            });
        }
        build();
    })();

    // ---- tabs ---------------------------------------------------------
    function showTab(name) {
        root.querySelectorAll('[data-tab]').forEach(function (b) {
            b.setAttribute('aria-selected', b.getAttribute('data-tab') === name ? 'true' : 'false');
        });
        root.querySelectorAll('[data-body]').forEach(function (d) {
            d.hidden = d.getAttribute('data-body') !== name;
        });
    }
    root.querySelectorAll('[data-tab]').forEach(function (b) {
        b.addEventListener('click', function () { showTab(b.getAttribute('data-tab')); });
    });
    // The KPI cards are the headline numbers; clicking one should show the
    // rows behind it rather than being decoration.
    root.querySelectorAll('[data-goto]').forEach(function (b) {
        b.addEventListener('click', function () { showTab(b.getAttribute('data-goto')); });
    });

    // ---- 未読: mark one or all read -------------------------------------
    // Through the routes the project screen uses (issue/{id}/read, reads), which check the
    // project and the issue as they always do.
    (function () {
        var token = document.querySelector('meta[name="csrf-token"]');
        token = token ? token.getAttribute('content') : '';
        var tabCount = document.getElementById('pp-unread-count');
        var kpiCount = document.getElementById('pp-kpi-unread');
        var FAIL = @json($t('read_fail'));
        function post(url, body) {
            return fetch(url, {
                method: 'POST', credentials: 'same-origin',
                headers: { 'Content-Type': 'application/x-www-form-urlencoded', 'X-CSRF-TOKEN': token, 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' },
                body: body
            }).then(function (r) { if (!r.ok) { throw new Error(r.status); } return r.json(); })
              .then(function (j) { if (!j || !j.ok) { throw new Error('not ok'); } return j; });
        }
        function less(n) {
            [tabCount, kpiCount].forEach(function (el) {
                if (el) { el.textContent = String(Math.max(0, Number(el.textContent || 0) - n)); }
            });
        }
        function gone(row) {
            row.classList.add('done');
            setTimeout(function () { if (row.parentNode) { row.parentNode.removeChild(row); } }, 250);
        }
        function failed() { if (window.toastr) { window.toastr.error(FAIL); } else { window.alert(FAIL); } }
        root.addEventListener('click', function (ev) {
            var b = ev.target.closest('.pp-uread');
            if (!b) { return; }
            ev.preventDefault();
            var row = b.closest('.pp-urow');
            if (!row || b.disabled) { return; }
            b.disabled = true;
            post(row.getAttribute('data-read'), 'read=1').then(function () { gone(row); less(1); })
                .catch(function () { b.disabled = false; failed(); });
        });
        // An issue opened from a list of this page is read in the panel that comes over the
        // page (resources/js/issue-panel.js): its row of 未読 goes and the counts go down, as
        // with 既読にする. The issue's own screen has told the server already.
        document.addEventListener('pp:issue-panel', function onPanel(ev) {
            if (document.querySelector('.pp-dash') !== root) { document.removeEventListener('pp:issue-panel', onPanel); return; }
            var d = ev.detail || {};
            if (d.type !== 'shown' || !d.page) { return; }
            Array.prototype.forEach.call(root.querySelectorAll('.pp-urow:not(.done)'), function (row) {
                var a = row.querySelector('a.pp-row');
                var href = a ? String(a.href) : '';
                var at = href.indexOf('#issue-');
                if (at < 0) { return; }
                var page = href.slice(0, at).replace(/\/+$/, '');
                var ref = href.slice(at + 7).split('?')[0];
                try { ref = decodeURIComponent(ref); } catch (e) { /* as it is */ }
                if (page === d.page && ref.toUpperCase() === String(d.ref || '').toUpperCase()) { gone(row); less(1); }
            });
        });
        var all = document.getElementById('pp-unread-all');
        if (all) {
            all.addEventListener('click', function (ev) {
                ev.preventDefault();
                var rows = Array.prototype.slice.call(root.querySelectorAll('.pp-urow:not(.done)'));
                if (!rows.length) { return; }
                // one request per project, the ids of its rows
                var by = {};
                rows.forEach(function (r) {
                    var u = r.getAttribute('data-reads');
                    (by[u] = by[u] || []).push(r);
                });
                var total = Number((tabCount && tabCount.textContent) || 0);
                Promise.all(Object.keys(by).map(function (u) {
                    return post(u, 'read=1&ids=' + encodeURIComponent(by[u].map(function (r) { return r.getAttribute('data-id'); }).join(',')))
                        .then(function () { by[u].forEach(gone); less(by[u].length); return true; }, function () { return false; });
                })).then(function (oks) {
                    if (oks.indexOf(false) >= 0) { failed(); return; }
                    // more than the list showed: the next ones come with the page
                    if (total > rows.length) { location.reload(); }
                });
            });
        }
    })();

    // ---- 最近の更新: 自分に関係 / すべて ------------------------------------
    (function () {
        var body = root.querySelector('.pp-feedbody');
        var seg = root.querySelector('.pp-fseg');
        if (!body || !seg) { return; }
        function paint(mode) {
            seg.querySelectorAll('[data-feed]').forEach(function (b) {
                b.setAttribute('aria-pressed', b.getAttribute('data-feed') === mode ? 'true' : 'false');
            });
            body.classList.toggle('only-mine', mode === 'mine');
            // a day with nothing left under it loses its header
            var head = null, shown = 0, any = 0;
            var close = function () { if (head) { head.hidden = shown === 0; } };
            body.querySelectorAll('.pp-fday, .pp-fd').forEach(function (el) {
                if (el.classList.contains('pp-fday')) { close(); head = el; shown = 0; return; }
                if (mode !== 'mine' || el.hasAttribute('data-mine')) { shown++; any++; }
            });
            close();
            var none = document.getElementById('pp-feed-none');
            if (none) { none.hidden = !(mode === 'mine' && any === 0 && body.querySelector('.pp-fd')); }
            var more = body.querySelector('.pp-fmore');
            if (more && mode === 'mine') { more.open = true; }
        }
        seg.addEventListener('click', function (ev) {
            var b = ev.target.closest('[data-feed]');
            if (!b) { return; }
            var mode = b.getAttribute('data-feed');
            PREFS.set('feed', mode === 'mine' ? 'mine' : null);
            paint(mode);
        });
        paint(PREFS.get('feed') === 'mine' ? 'mine' : 'all');
    })();

    // ---- the panels: fold, move up / down in their column, hide ------------
    (function () {
        var W = @json($panelWords);
        var cols = {};
        root.querySelectorAll('[data-pcol]').forEach(function (c) { cols[c.getAttribute('data-pcol')] = c; });
        var panels = function (col) { return Array.prototype.slice.call(col.querySelectorAll(':scope > [data-panel]')); };
        var names = {};
        root.querySelectorAll('[data-panel]').forEach(function (p) {
            var h = p.querySelector('.pp-ph');
            names[p.getAttribute('data-panel')] = h ? h.textContent.replace(/\s+/g, ' ').trim().split(' (')[0].slice(0, 30) : p.getAttribute('data-panel');
        });
        function save() {
            var order = {};
            Object.keys(cols).forEach(function (k) { order[k] = panels(cols[k]).map(function (p) { return p.getAttribute('data-panel'); }); });
            PREFS.set('order', order);
        }
        function paintHidden() {
            var hide = PREFS.get('hide') || {};
            var fold = PREFS.get('fold') || {};
            var chips = document.getElementById('pp-layout-hidden');
            var bar = document.getElementById('pp-layoutbar');
            if (chips) { chips.textContent = ''; }
            var n = 0;
            root.querySelectorAll('[data-panel]').forEach(function (p) {
                var id = p.getAttribute('data-panel');
                p.hidden = !!hide[id];
                p.classList.toggle('folded', !!fold[id]);
                if (hide[id] && chips) {
                    var b = document.createElement('button');
                    b.type = 'button';
                    b.setAttribute('data-unhide', id);
                    b.textContent = '+ ' + names[id];
                    chips.appendChild(b);
                    n++;
                }
            });
            var custom = !!(PREFS.get('order') || n || Object.keys(fold).length);
            if (bar) {
                bar.hidden = !custom;
                bar.querySelector('.lb').hidden = n === 0;
            }
        }
        // the order kept, panels unknown to it (new ones) stay where the page put them
        var order = PREFS.get('order');
        if (order && typeof order === 'object') {
            Object.keys(order).forEach(function (k) {
                if (!cols[k] || !Array.isArray(order[k])) { return; }
                order[k].forEach(function (id) {
                    var p = root.querySelector('[data-panel="' + String(id).replace(/[^a-z]/g, '') + '"]');
                    if (p) { cols[k].appendChild(p); }
                });
            });
        }
        root.querySelectorAll('[data-panel]').forEach(function (p) {
            var h = p.querySelector('.pp-ph');
            if (!h) { return; }
            var tools = document.createElement('span');
            tools.className = 'pp-ptools';
            [['fold', 'fa-minus'], ['up', 'fa-chevron-up'], ['down', 'fa-chevron-down'], ['hide', 'fa-times']].forEach(function (t) {
                var b = document.createElement('button');
                b.type = 'button';
                b.setAttribute('data-ptool', t[0]);
                b.title = W[t[0]];
                b.setAttribute('aria-label', W[t[0]]);
                b.innerHTML = '<i class="fa ' + t[1] + '"></i>';
                tools.appendChild(b);
            });
            h.appendChild(tools);
        });
        root.addEventListener('click', function (ev) {
            var b = ev.target.closest('[data-ptool]');
            if (b) {
                ev.preventDefault();
                ev.stopPropagation();
                var p = b.closest('[data-panel]');
                var id = p.getAttribute('data-panel');
                var tool = b.getAttribute('data-ptool');
                if (tool === 'fold' || tool === 'hide') {
                    var map = PREFS.get(tool) || {};
                    if (map[id]) { delete map[id]; } else { map[id] = true; }
                    PREFS.set(tool, Object.keys(map).length ? map : null);
                } else {
                    var sib = tool === 'up' ? p.previousElementSibling : p.nextElementSibling;
                    while (sib && !sib.hasAttribute('data-panel')) { sib = tool === 'up' ? sib.previousElementSibling : sib.nextElementSibling; }
                    if (sib) {
                        p.parentNode.insertBefore(p, tool === 'up' ? sib : sib.nextElementSibling);
                    } else {
                        // past the end of its column: into the other one
                        var other = p.parentNode.getAttribute('data-pcol') === 'left' ? cols.right : cols.left;
                        if (other) {
                            var list = panels(other);
                            if (tool === 'up') { other.appendChild(p); } else { other.insertBefore(p, list[0] || null); }
                        }
                    }
                    save();
                }
                paintHidden();
                return;
            }
            var u = ev.target.closest('[data-unhide]');
            if (u) {
                var hide = PREFS.get('hide') || {};
                delete hide[u.getAttribute('data-unhide')];
                PREFS.set('hide', Object.keys(hide).length ? hide : null);
                paintHidden();
            }
        });
        var reset = document.getElementById('pp-layout-reset');
        if (reset) {
            reset.addEventListener('click', function (ev) {
                ev.preventDefault();
                ['order', 'hide', 'fold'].forEach(function (k) { PREFS.set(k, null); });
                location.reload();
            });
        }
        paintHidden();
    })();

    // ---- recently viewed ---------------------------------------------
    // Written by the portal page whenever an issue detail opens; read here.
    // Everything is inserted through textContent, because these strings come
    // back out of localStorage, not out of the server's escaping.
    (function () {
        var entries = [];
        // Kept per person by the issue screen (recentPush in resources/js/src/routing.js).
        var recentKey = @json('pp_recent.u' . intval(\Exment::getUserId()));
        try { entries = JSON.parse(localStorage.getItem(recentKey) || '[]'); } catch (e) { entries = []; }
        if (!Array.isArray(entries) || !entries.length) { return; }
        var body = root.querySelector('[data-body="recent"]');
        var count = document.getElementById('pp-recent-count');
        if (!body || !count) { return; }
        body.textContent = '';
        entries.slice(0, 20).forEach(function (e) {
            if (!e || !e.u) { return; }
            var a = document.createElement('a');
            a.className = 'pp-row';
            a.href = String(e.u);
            var pj = document.createElement('span');
            pj.className = 'pj';
            pj.textContent = String(e.p || '');
            var key = document.createElement('span');
            key.className = 'key';
            key.textContent = String(e.k || '');
            var sub = document.createElement('span');
            sub.className = 'sub';
            sub.textContent = String(e.s || '');
            sub.title = sub.textContent;
            a.appendChild(pj); a.appendChild(key); a.appendChild(sub);
            // the parent issue, when the issue screen knew it (recentPush: pk, ps, pu): on a line
            // of its own under the row, as in the other tabs
            if (e.pu && e.pk) {
                a.setAttribute('data-pa-id', String(e.pu));
                a.setAttribute('data-pa-k', String(e.pk));
                a.setAttribute('data-pa-s', String(e.ps || ''));
                a.setAttribute('data-pa-u', String(e.pu));
                var wrap = document.createElement('div');
                wrap.className = 'pp-prow';
                var line = document.createElement('div');
                line.className = 'pp-pline';
                var pa = document.createElement('a');
                pa.className = 'pa';
                pa.href = String(e.pu);
                pa.setAttribute('data-pp-aside', '');
                pa.setAttribute('data-pp-subject', String(e.ps || ''));
                var paWord = document.getElementById('pp-bypa');
                paWord = paWord ? String(paWord.getAttribute('data-parent') || '') : '';
                pa.title = paWord + ': ' + String(e.pk) + ' ' + String(e.ps || '');
                var sr = document.createElement('span');
                sr.className = 'pp-sr';
                sr.textContent = paWord + ': ';
                var ic = document.createElement('i');
                ic.className = 'fa fa-level-up';
                ic.setAttribute('aria-hidden', 'true');
                var pk = document.createElement('span');
                pk.className = 'k';
                pk.textContent = String(e.pk);
                pa.appendChild(sr); pa.appendChild(ic); pa.appendChild(document.createTextNode(' ')); pa.appendChild(pk);
                pa.appendChild(document.createTextNode(String(e.ps || '')));
                line.appendChild(pa);
                wrap.appendChild(a); wrap.appendChild(line);
                body.appendChild(wrap);
                return;
            }
            body.appendChild(a);
        });
        count.textContent = String(body.children.length);
    })();

    // ---- 親ごと: the rows of each tab under their parent issue ----------
    // Kept in this browser per person, for each list (pp_bypar.u<id>: asg, today, dash, all).
    // The rows are moved, not drawn again: the order they came in is kept (data-pp-i) and put
    // back when it is turned off. Everything goes through textContent.
    (function () {
        var btn = document.getElementById('pp-bypa');
        if (!btn) { return; }
        var KEY = 'pp_bypar.u' + String(ME);
        var prefs = function () { try { var v = JSON.parse(localStorage.getItem(KEY) || '{}'); return v && typeof v === 'object' && !Array.isArray(v) ? v : {}; } catch (e) { return {}; } };
        var on = !!prefs().dash;
        var NONE = String(btn.getAttribute('data-none') || '');
        var WORD = String(btn.getAttribute('data-parent') || '');
        function itemsOf(body) {
            return Array.prototype.filter.call(body.children, function (c) {
                return c.classList.contains('pp-urow') || c.classList.contains('pp-prow') || (c.tagName === 'A' && c.classList.contains('pp-row'));
            });
        }
        function paOf(item) {
            var a = item.classList.contains('pp-urow') || item.classList.contains('pp-prow') ? item.querySelector('a.pp-row') : item;
            return a && a.getAttribute('data-pa-id') ? { id: a.getAttribute('data-pa-id'), k: a.getAttribute('data-pa-k') || '', s: a.getAttribute('data-pa-s') || '', u: a.getAttribute('data-pa-u') || '' } : null;
        }
        function head(pa, n) {
            var d = document.createElement('div');
            d.className = 'pp-pah';
            if (pa) {
                var ic = document.createElement('i');
                ic.className = 'fa fa-level-up';
                ic.setAttribute('aria-hidden', 'true');
                d.appendChild(ic);
                var a = document.createElement('a');
                a.href = pa.u;
                a.setAttribute('data-pp-aside', '');
                a.setAttribute('data-pp-subject', pa.s);
                var sr = document.createElement('span');
                sr.className = 'pp-sr';
                sr.textContent = WORD + ': ';
                var k = document.createElement('span');
                k.className = 'k';
                k.textContent = pa.k;
                a.appendChild(sr); a.appendChild(k); a.appendChild(document.createTextNode(pa.s));
                d.appendChild(a);
            } else {
                var t = document.createElement('span');
                t.textContent = NONE;
                d.appendChild(t);
            }
            var c = document.createElement('span');
            c.className = 'c';
            c.textContent = String(n);
            d.appendChild(c);
            return d;
        }
        function apply() {
            root.classList.toggle('pp-bypa-on', on);
            btn.setAttribute('aria-pressed', on ? 'true' : 'false');
            root.querySelectorAll('[data-body]').forEach(function (body) {
                Array.prototype.forEach.call(body.querySelectorAll(':scope > .pp-pah'), function (h) { body.removeChild(h); });
                var items = itemsOf(body);
                if (!items.length) { return; }
                items.forEach(function (it, i) { if (!it.hasAttribute('data-pp-i')) { it.setAttribute('data-pp-i', String(i)); } });
                items.sort(function (x, y) { return Number(x.getAttribute('data-pp-i')) - Number(y.getAttribute('data-pp-i')); });
                var ref = body.querySelector(':scope > .pp-more');
                var frag = document.createDocumentFragment();
                if (!on) {
                    items.forEach(function (it) { frag.appendChild(it); });
                } else {
                    // a parent where its first row was, 「親なし」 last
                    var groups = [], at = {}, none = null;
                    items.forEach(function (it) {
                        var pa = paOf(it);
                        if (!pa) { (none = none || { pa: null, rows: [] }).rows.push(it); return; }
                        if (!at[pa.id]) { at[pa.id] = { pa: pa, rows: [] }; groups.push(at[pa.id]); }
                        at[pa.id].rows.push(it);
                    });
                    if (none) { groups.push(none); }
                    groups.forEach(function (g) {
                        frag.appendChild(head(g.pa, g.rows.length));
                        g.rows.forEach(function (it) { frag.appendChild(it); });
                    });
                }
                body.insertBefore(frag, ref);
            });
        }
        btn.addEventListener('click', function () {
            on = !on;
            var v = prefs();
            if (on) { v.dash = 1; } else { delete v.dash; }
            try { localStorage.setItem(KEY, JSON.stringify(v)); } catch (e) { /* full or blocked */ }
            apply();
        });
        if (on) { apply(); }
    })();

    // ---- star ---------------------------------------------------------
    var TOKEN = document.querySelector('meta[name="csrf-token"]');
    TOKEN = TOKEN ? TOKEN.getAttribute('content') : '';
    var TABLE = @json($project_table);

    root.querySelectorAll('[data-star]').forEach(function (b) {
        b.addEventListener('click', function () {
            if (b.disabled) { return; }
            var id = b.getAttribute('data-star');
            var on = b.getAttribute('aria-pressed') === 'true';
            b.disabled = true;
            // Flipped before the answer comes back, and put back if it fails:
            // a star is a one bit preference, and waiting on a round trip to
            // see it move makes the whole grid feel broken.
            paint(!on);
            fetch(b.getAttribute('data-url'), {
                method: 'POST',
                credentials: 'same-origin',
                headers: {
                    'Content-Type': 'application/x-www-form-urlencoded',
                    'X-CSRF-TOKEN': TOKEN,
                    'X-Requested-With': 'XMLHttpRequest'
                },
                body: 'star_type=star&target_type=' + encodeURIComponent(TABLE) + '&target_id=' + encodeURIComponent(id)
            }).then(function (r) {
                if (!r.ok) { throw new Error(r.status); }
                return r.json();
            }).then(function (j) {
                paint(!!j.on);
            }).catch(function () {
                paint(on);
            }).then(function () {
                b.disabled = false;
            });

            function paint(state) {
                b.setAttribute('aria-pressed', state ? 'true' : 'false');
                b.querySelector('i').className = 'fa ' + (state ? 'fa-star' : 'fa-star-o');
            }
        });
    });
})();
</script>

@if($create['can'])
@php
    // Hoisted: Blade 12 rejects a multi-line array literal inside @json().
    $npjLang = [
        'create' => PortalDefinition::trans('newpj.create'),
        'creating' => PortalDefinition::trans('newpj.creating'),
        'failed' => PortalDefinition::trans('newpj.failed'),
        'required' => PortalDefinition::trans('ned_required'),
        // The sentences for a failure the form did not word itself - an
        // expired session, a proxy's page, a dropped line - picked by the
        // HTTP status, so no English status text ever reaches the screen.
        'http' => PortalDefinition::httpErrors(),
    ];
@endphp
<script>
(function () {
    'use strict';
    var wrap = document.getElementById('pp-npj');
    if (!wrap || wrap.dataset.ppBound) { return; }
    wrap.dataset.ppBound = '1';

    var TOKEN = document.querySelector('meta[name="csrf-token"]');
    TOKEN = TOKEN ? TOKEN.getAttribute('content') : '';
    var API = @json($create['api']);
    var LANG = @json($npjLang);
    var DEFAULTS = @json($create['defaults']);

    var nameInput = document.getElementById('pp-npj-name');
    var keyInput = document.getElementById('pp-npj-key');
    var parentSelect = document.getElementById('pp-npj-parent');
    var submitBtn = document.getElementById('pp-npj-submit');

    // The same rule as the portal page: the server's own Japanese sentence
    // when it sent one (ok:false + message), otherwise one picked by the
    // HTTP status (0 = no answer), otherwise the form's own fallback. Never
    // the machine code, the raw detail or a transport string.
    function errText(status, body, fallback) {
        if (body && typeof body === 'object' && body.ok === false
            && typeof body.message === 'string' && body.message.trim() !== '') {
            return body.message;
        }
        var http = LANG.http || {};
        var said = http.messages || {};
        var key = (http.status && Object.prototype.hasOwnProperty.call(http.status, String(status)))
            ? http.status[String(status)] : null;
        if (!key && typeof status === 'number' && status >= 500) { key = 'server'; }
        var text = key && Object.prototype.hasOwnProperty.call(said, key) ? said[key] : '';
        return text || fallback || said.other || '';
    }
    // pp-not-exment: an answer of something in front of the site (a firewall,
    // a proxy), not of Exment. Exment's own check (ExmentBlockedNotice, from
    // Exment 7.3) when the page has it; else a 403 that is not JSON. Exment
    // shows its notice of the block; this form says the same, never that the
    // user has no permission.
    function ppNotExment(r, text) {
        var notice = window.ExmentBlockedNotice;
        if (notice && typeof notice.isBlockedXhr === 'function') {
            try {
                return !!notice.isBlockedXhr({
                    status: r.status,
                    responseText: String(text || ''),
                    getResponseHeader: function (name) {
                        return r.headers && typeof r.headers.get === 'function' ? r.headers.get(name) : null;
                    }
                }, true);
            } catch (e) { /* the rule below */ }
        }
        if (r.status !== 403) { return false; }
        try { JSON.parse(String(text || '')); return false; } catch (e) { return true; }
    }
    // pp-not-exment:end
    function slot(name) {
        return wrap.querySelector('.pp-npj-err[data-err="' + name + '"]');
    }
    function clearErrors() {
        wrap.querySelectorAll('.pp-npj-err').forEach(function (el) {
            el.textContent = '';
            el.classList.remove('on');
        });
    }
    // Everything shown here is server text or user input - always assigned
    // through textContent, never markup.
    function putError(name, messages) {
        var el = slot(name) || slot('_top');
        if (!el) { return; }
        var text = Array.isArray(messages) ? messages.join('\n') : String(messages);
        el.textContent = (el.textContent ? el.textContent + '\n' : '') + text;
        el.classList.add('on');
    }

    function open() {
        clearErrors();
        wrap.hidden = false;
        window.requestAnimationFrame(function () { nameInput.focus(); });
    }
    function close() {
        wrap.hidden = true;
        clearErrors();
        // Leaving the hash behind would block the next #new-project click
        // from firing a hashchange at all.
        if (location.hash === '#new-project' && history.replaceState) {
            history.replaceState(null, '', location.pathname + location.search);
        }
    }

    // M10: the first steps' panel, unless closed for good on this browser;
    // its プロジェクトを作る opens the same dialog as the panel head's link.
    (function () {
        var first = document.getElementById('pp-first');
        var hidden = false;
        try { hidden = localStorage.getItem('pmportal.firststeps') === '0'; } catch (e) { hidden = false; }
        if (first && !hidden) { first.hidden = false; }
        var hide = document.getElementById('pp-first-hide');
        if (hide && first) {
            hide.addEventListener('click', function () {
                first.hidden = true;
                try { localStorage.setItem('pmportal.firststeps', '0'); } catch (e) { /* ignore */ }
            });
        }
        document.querySelectorAll('.pp-first-newpj').forEach(function (a) {
            a.addEventListener('click', function (ev) {
                ev.preventDefault();
                var open = document.getElementById('pp-newpj-open');
                if (open) { open.click(); }
            });
        });
    })();
    var opener = document.getElementById('pp-newpj-open');
    if (opener) { opener.addEventListener('click', open); }
    wrap.querySelector('.pp-npj-back').addEventListener('click', close);
    wrap.querySelector('.pp-npj-x').addEventListener('click', close);
    document.getElementById('pp-npj-cancel').addEventListener('click', close);
    // pjax keeps these document/window listeners alive after this dashboard
    // is swapped out. The delegated click below would then swallow the top
    // bar's プロジェクトの追加 on the NEXT page - preventDefault on a link
    // that is supposed to navigate back here - so each handler retires
    // itself the moment its modal is no longer the one in the document.
    function alive() { return document.getElementById('pp-npj') === wrap; }
    document.addEventListener('keydown', function onKey(ev) {
        if (!alive()) { document.removeEventListener('keydown', onKey); return; }
        if ((ev.key === 'Escape' && !ev.isComposing && ev.keyCode !== 229) && !wrap.hidden) { close(); }
    });
    // The top bar's プロジェクトの追加 points at this page with #new-project;
    // when this page is already open that navigation is a no-op, so the
    // click itself opens the modal.
    document.addEventListener('click', function onClick(ev) {
        if (!alive()) { document.removeEventListener('click', onClick); return; }
        var a = ev.target.closest('.pp-top-newpj');
        if (a) { ev.preventDefault(); open(); }
    });
    function openOnHash() {
        if (location.hash === '#new-project') { open(); }
    }
    window.addEventListener('hashchange', function onHash() {
        if (!alive()) { window.removeEventListener('hashchange', onHash); return; }
        openOnHash();
    });
    openOnHash();

    // The key rule is uppercase-only; typing lowercase and being told off
    // for it would be pointless friction.
    keyInput.addEventListener('input', function () {
        var pos = keyInput.selectionStart;
        keyInput.value = keyInput.value.toUpperCase();
        try { keyInput.setSelectionRange(pos, pos); } catch (e) { /* type=hidden etc. */ }
    });
    [nameInput, keyInput, parentSelect].forEach(function (el) {
        if (el) { el.addEventListener('input', clearErrors); }
    });

    document.getElementById('pp-npj-form').addEventListener('submit', function (ev) {
        ev.preventDefault();
        clearErrors();

        var missing = false;
        [nameInput, keyInput].forEach(function (el) {
            if (el.value.trim() === '') {
                putError(el.getAttribute('data-col'), LANG.required);
                missing = true;
            }
        });
        if (missing) { return; }

        // The column defaults first, so a new project starts with the same
        // switches the admin form would have offered; the typed fields win.
        var value = {};
        Object.keys(DEFAULTS).forEach(function (col) { value[col] = DEFAULTS[col]; });
        value[nameInput.getAttribute('data-col')] = nameInput.value.trim();
        value[keyInput.getAttribute('data-col')] = keyInput.value.trim();
        if (parentSelect && parentSelect.value !== '') {
            value[parentSelect.getAttribute('data-col')] = parentSelect.value;
        }

        submitBtn.disabled = true;
        submitBtn.textContent = LANG.creating;
        fetch(API, {
            method: 'POST',
            credentials: 'same-origin',
            headers: {
                'Content-Type': 'application/json',
                'X-CSRF-TOKEN': TOKEN,
                'X-Requested-With': 'XMLHttpRequest'
            },
            body: JSON.stringify({ value: value })
        }).then(function (r) {
            return r.text().then(function (text) {
                // refused before Exment: said as a block, as the portal's own sentence
                if (ppNotExment(r, text)) {
                    return { status: r.status, body: { ok: false, message: ((LANG.http || {}).messages || {}).blocked || '' } };
                }
                var j = null;
                try { j = text ? JSON.parse(text) : null; } catch (e) { j = null; }
                return { status: r.status, body: j };
            }, function () { return { status: r.status, body: null }; });
        }, function () {
            return { status: 0, body: null };
        }).then(function (res) {
            var j = res.body || {};
            if (res.status === 200 && j.ok && j.id) {
                // Straight into the new project's settings tab, the way
                // Backlog lands on 基本設定 after a create.
                location.href = location.pathname.replace(/\/+$/, '') + '/' + j.id + '#settings';
                return;
            }
            // Per-field messages are the server's own Japanese; anything else
            // is worded from the status, never from the code or raw detail.
            if (j.ok === false && j.fields && typeof j.fields === 'object') {
                Object.keys(j.fields).forEach(function (col) { putError(col, j.fields[col]); });
            } else {
                putError('_top', errText(res.status, j, LANG.failed));
            }
            submitBtn.disabled = false;
            submitBtn.textContent = LANG.create;
        });
    });
})();
</script>
@endif
