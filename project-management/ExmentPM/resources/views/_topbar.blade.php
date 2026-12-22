@php
    use App\Plugins\ExmentPM\PortalDefinition;

    $tt = function ($key, $args = []) {
        return PortalDefinition::trans('top.' . $key, $args);
    };

    // The launch row a project grows on hover - the same list the
    // dashboard panel offers, so both name the portal's tabs alike.
    $topbarLaunch = [
        ['new', PortalDefinition::trans('add_issue')],
        ['issues', PortalDefinition::trans('tab_issues')],
        ['board', PortalDefinition::trans('tab_board')],
        ['gantt', PortalDefinition::trans('tab_gantt')],
        ['burndown', PortalDefinition::trans('tab_burndown')],
        ['wiki', PortalDefinition::trans('tab_wiki')],
        ['files', PortalDefinition::trans('tab_files')],
    ];

    // Built here rather than inline in @json(): Blade 12's bracket
    // validator rejects a multi-line array inside directive parentheses.
    $topbarLang = [
        'searching' => $tt('searching'),
        'ntc_none' => PortalDefinition::trans('ntc.none'),
        'ntc_fail' => PortalDefinition::trans('ntc.fail'),
        'push_denied' => PortalDefinition::trans('push.denied'),
        'push_failed' => PortalDefinition::trans('push.failed'),
        'push_ios' => PortalDefinition::trans('push.ios_help'),
        'no_results' => $tt('no_results'),
        'more_results' => $tt('more_results'),
        'no_recent' => $tt('no_recent'),
        'parent' => PortalDefinition::trans('all.parent'),
        'no_projects' => $tt('no_projects'),
        'pj_loading' => $tt('pj_loading'),
        'pj_no_match' => $tt('pj_no_match'),
        'pj_settings' => $tt('pj_settings'),
        'pj_open' => $tt('pj_open'),
        'pj_overdue' => $tt('pj_overdue'),
        'pj_mine' => $tt('pj_mine'),
        'pj_progress' => $tt('pj_progress'),
        'pj_star_on' => $tt('pj_star_on'),
        'pj_star_off' => $tt('pj_star_off'),
        'pj_parent' => $tt('pj_parent'),
        'archived_tag' => PortalDefinition::trans('archived_tag'),
        'fold_open' => PortalDefinition::trans('fold_open'),
        'fold_close' => PortalDefinition::trans('fold_close'),
        'pj_drag' => PortalDefinition::trans('drag_sort'),
        'launch' => $topbarLaunch,
    ];

    // UX-D: the project open now (its name on the phone's bar, and its
    // own 課題の追加), and whether it may be added to.
    $topbarCur = null;
    foreach ($topbar['projects'] as $p) {
        if ($topbar['current'] !== null && $p['id'] === $topbar['current']) { $topbarCur = $p; }
    }
    $topbarCurAdd = $topbarCur !== null && !$topbarCur['archived'] && !empty($topbarCur['can_add']);
    // what the script of the top bar (a cached asset) needs that differs by person and language;
    // made here, not inside @json( ): Blade cuts a directive at its first ")" (intval(...) broke it)
    $topbarData = [
        'pwa' => $topbar['pwa'] ?? null,
        'lang' => $topbarLang,
        'recentKey' => 'pp_recent.u' . intval(\Exment::getUserId()),
        'iosHelp' => PortalDefinition::trans('pwa.ios_help'),
        'teamsSaved' => strval(PortalDefinition::trans('teams.saved')),
        // the words of the panel an issue opens in (resources/js/issue-panel.js)
        'panel' => [
            'title' => strval(PortalDefinition::trans('panel.title')),
            'prev' => strval(PortalDefinition::trans('nav_prev')),
            'next' => strval(PortalDefinition::trans('nav_next')),
            'pos' => strval(PortalDefinition::trans('nav_pos')),
            'own' => strval(PortalDefinition::trans('panel.own')),
            'close' => strval(PortalDefinition::trans('m_close')),
            'back' => strval(PortalDefinition::trans('panel.back')),
            // the user's choice: 'panel' or 'page' (the issue's own page, as before the panel), and where it is saved
            'mode' => ($topbar['issue_open'] ?? 'panel') === 'page' ? 'page' : 'panel',
            'mode_url' => strval($topbar['issue_open_url'] ?? ''),
            'mode_label' => strval(PortalDefinition::trans('panel.mode')),
            'mode_list' => strval(PortalDefinition::trans('panel.mode_list')),
            'loading' => strval(PortalDefinition::trans('m_loading')),
            'missing' => strval(PortalDefinition::trans('panel.missing')),
        ],
    ];
@endphp

{{-- Global bar shared by every portal page - Backlog's top navigation.
     Colors read the SPA theme variables and fall back to the portal
     defaults, so the same file serves the themed project page and the
     unthemed dashboard alike. --}}
<link rel="stylesheet" href="{{ PortalDefinition::assetUrl('topbar_style') }}">

<nav class="pp-top" id="pp-top" data-search-url="{{ $topbar['search_url'] }}"
     data-projects-url="{{ $topbar['projects_url'] }}"
     data-project-table="{{ $topbar['project_table'] }}"
     data-current="{{ $topbar['current'] }}"
     aria-label="{{ PortalDefinition::trans('title') }}">
    {{-- M2: on a phone the bar is one line - this menu, the project, search,
         the bell and add. The menu shows the other entries below it. --}}
    <button type="button" class="pp-top-burger" aria-expanded="false" title="{{ PortalDefinition::trans('top_menu') }}" aria-label="{{ PortalDefinition::trans('top_menu') }}">
        <i class="fa fa-bars"></i>
    </button>
    <a class="pp-top-home {{ $topbar['current'] === null && !in_array(($topbar['page'] ?? ''), ['ranking', 'today', 'upcoming', 'inbox', 'assignees', 'strengths'], true) ? 'on' : '' }}" href="{{ $topbar['dashboard_url'] }}">
        <i class="fa fa-home"></i><span>{{ $tt('dashboard') }}</span>
    </a>

    <div class="pp-top-dd pp-top-pjdd">
        <button type="button" aria-haspopup="true" aria-expanded="false">
            <i class="fa fa-folder-open-o"></i><span class="pp-top-pjlbl">{{ $tt('projects') }}</span>
            @if($topbarCur)<span class="pp-top-curpj">{{ $topbarCur['name'] }}</span>@endif
            <i class="fa fa-caret-down"></i>
        </button>
        <div class="pp-top-menu pp-top-pjmenu" data-projects hidden>
            <div class="pp-pjm-head">
                <span class="ti">{{ $tt('projects') }}</span>
                {{-- fold the project tree like the issue tree --}}
                <span class="pp-pjm-fold" id="pp-pjm-fold" hidden>
                    <a href="javascript:void(0);" id="pp-pjm-open">{{ PortalDefinition::trans('pj_open_all') }}</a> /
                    <a href="javascript:void(0);" id="pp-pjm-close">{{ PortalDefinition::trans('pj_close_all') }}</a>
                </span>
                {{-- Backlog's プロジェクト横断 corner. The portal's own
                     cross-project search is the box in this same bar, so the
                     link puts the cursor in it rather than opening a screen
                     that would only ask the same question again. --}}
                <span class="rt">{{ $tt('pj_cross') }}
                    <a href="javascript:void(0);" id="pp-pjm-find">{{ $tt('pj_find') }}</a>
                    {{-- strengths and assignment proposals (a feature, off at first): here and beside the title of
                         the issues by assignee, not an entry of the bar, which has no room for one more --}}
                    @if(!empty($topbar['strengths_url'])) / <a href="{{ $topbar['strengths_url'] }}">{{ PortalDefinition::trans('strengths.link') }}</a>@endif</span>
            </div>
            <div class="pp-pjm-sbox">
                <i class="fa fa-search"></i>
                <input id="pp-pjm-q" type="search" autocomplete="off" spellcheck="false"
                       placeholder="{{ $tt('pj_search_ph') }}" aria-label="{{ $tt('pj_search_ph') }}">
                <button type="button" class="cl" id="pp-pjm-clear" hidden
                        aria-label="{{ $tt('pj_clear') }}" title="{{ $tt('pj_clear') }}">&times;</button>
            </div>
            {{-- Rendered here so the menu is never empty and still works
                 without javascript; the fetch swaps these for panel rows. --}}
            <div class="pp-pjm-list" id="pp-pjm-list">
                @forelse($topbar['projects'] as $p)
                <a class="pp-top-mi {{ $topbar['current'] === $p['id'] ? 'cur' : '' }}" href="{{ $p['url'] }}"
                   data-find="{{ mb_strtolower($p['name'] . ' ' . $p['key']) }}"
                   @if(!empty($p['depth'])) style="padding-left:{{ 13 + 22 * min(intval($p['depth']), 4) }}px" @endif
                   @if($topbar['current'] === $p['id']) aria-current="true" @endif>
                    <i class="fa {{ $p['starred'] ? 'fa-star st' : 'fa-folder-o' }}"></i>
                    <span class="nm">{{ $p['name'] }}</span>
                    @if($p['key'] !== '')<span class="cd">{{ $p['key'] }}</span>@endif
                    @if($p['archived'])<span class="ar">{{ PortalDefinition::trans('archived_tag') }}</span>@endif
                </a>
                @empty
                <div class="pp-top-none" data-find="">{{ $tt('no_projects') }}</div>
                @endforelse
            </div>
            @if(!empty($topbar['can_create']))
            {{-- Lands on the dashboard, whose add-project modal opens on
                 this hash; the dashboard page intercepts the click instead. --}}
            <a class="pp-top-mi pp-top-newpj pp-pjm-foot" href="{{ $topbar['dashboard_url'] }}#new-project">
                <i class="fa fa-plus"></i>
                <span class="nm">{{ $tt('add_project') }}</span>
            </a>
            @endif
        </div>
    </div>

    <a class="pp-top-home {{ ($topbar['page'] ?? '') === 'ranking' ? 'on' : '' }}" href="{{ $topbar['ranking_url'] ?? '' }}">
        <i class="fa fa-trophy"></i><span>{{ $tt('ranking') }}</span>
    </a>

    {{-- the open issues by assignee across the projects (for meetings): a link, nothing is asked for it --}}
    @if(!empty($topbar['assignees_url']))
    <a class="pp-top-home {{ ($topbar['page'] ?? '') === 'assignees' ? 'on' : '' }}" href="{{ $topbar['assignees_url'] }}" @if(($topbar['page'] ?? '') === 'assignees') aria-current="page" @endif>
        <i class="fa fa-users"></i><span>{{ PortalDefinition::trans('asg.link') }}</span>
    </a>
    @endif

    @if(!empty($topbar['quick']))
    {{-- the user's 今日 / 近日 / 受信箱 (Feature management, off at first) --}}
    <a class="pp-top-home {{ in_array(($topbar['page'] ?? ''), ['today', 'upcoming', 'inbox'], true) ? 'on' : '' }}" href="{{ $topbar['quick']['today'] }}">
        <i class="fa fa-calendar-check-o"></i><span>{{ PortalDefinition::trans('quick.view_today') }}</span>
    </a>
    @endif

    <div class="pp-top-dd pp-top-recentdd">
        <button type="button" aria-haspopup="true" aria-expanded="false">
            <i class="fa fa-history"></i><span>{{ $tt('recent') }}</span><i class="fa fa-caret-down"></i>
        </button>
        {{-- Filled from localStorage on open: what this browser looked at
             lately, so the server neither knows nor cares. --}}
        <div class="pp-top-menu" data-recent hidden></div>
    </div>

    <button type="button" class="pp-top-stgl" aria-expanded="false" title="{{ $tt('search_ph') }}" aria-label="{{ $tt('search_ph') }}">
        <i class="fa fa-search"></i>
    </button>
    {{-- The bell: the person's own newest notices, a dropdown on a wide screen
         and a sheet on a phone, where Exment's list is a desktop table. A notice opens through
         Exment (marked read on the way). --}}
    <div class="pp-top-dd pp-top-belldd">
        <button type="button" class="pp-top-bell" aria-haspopup="true" aria-expanded="false" title="{{ PortalDefinition::trans('top_bell') }}" aria-label="{{ PortalDefinition::trans('top_bell') }}">
            <i class="fa fa-bell-o"></i><span class="n" hidden></span>
        </button>
        <div class="pp-top-menu pp-top-menu-r pp-top-notices" data-notices="{{ $topbar['notices_url'] ?? '' }}" hidden role="dialog" aria-label="{{ PortalDefinition::trans('top_bell') }}">
            <div class="pp-ntc-head">
                <span class="t">{{ PortalDefinition::trans('ntc.title') }}</span>
                <button type="button" class="pp-ntc-readall" hidden>{{ PortalDefinition::trans('ntc.read_all') }}</button>
                <button type="button" class="pp-ntc-close" aria-label="{{ PortalDefinition::trans('ntc.close') }}"><i class="fa fa-times"></i></button>
            </div>
            <div class="pp-ntc-list"><div class="pp-top-none">{{ PortalDefinition::trans('ntc.loading') }}</div></div>
            <a class="pp-ntc-all" href="{{ $topbar['notices_all_url'] ?? admin_url('notify_navbar') }}">{{ PortalDefinition::trans('ntc.all') }}</a>
        </div>
    </div>

    {{-- the right part: on a second line as a whole when the bar has no room for it (topbar.css) --}}
    <div class="pp-top-right">
    <div class="pp-top-search">
        <i class="fa fa-search"></i>
        <input id="pp-top-q" type="search" autocomplete="off" spellcheck="false"
               placeholder="{{ $tt('search_ph') }}" aria-label="{{ $tt('search_ph') }}">
        <span class="kbd">/</span>
        <div class="pp-top-menu pp-top-res" hidden></div>
    </div>

    @if(!empty($topbar['quick']))
    {{-- quick add in plain words, also with the key q --}}
    <button type="button" class="pp-top-quick" title="{{ PortalDefinition::trans('quick.button_tip') }}" aria-haspopup="dialog">
        <i class="fa fa-bolt"></i><span>{{ PortalDefinition::trans('quick.button') }}</span><span class="kbd">q</span>
    </button>
    @endif

    @php
        $open = array_filter($topbar['projects'], function ($p) { return !$p['archived']; });
        $addable = array_filter($open, function ($p) { return !empty($p['can_add']); });
    @endphp
    {{-- Somebody who may file an issue into none of their projects is not
         offered a menu whose every entry would be refused. With no project
         at all the menu stays, to say so. --}}
    {{-- POS-1: inside a project its 課題の追加 is on the project's own header row --}}
    @if(($addable || !$open) && $topbarCur === null)
    {{-- S5: the one 課題の追加. Inside a project it adds to that project at
         once ("#new" is the route of its form); ▾ picks another. --}}
    <div class="pp-top-dd pp-top-addwrap{{ $topbarCurAdd ? ' split' : '' }}">
        @if($topbarCurAdd)
        <a class="pp-top-addmain" href="#new" title="{{ $tt('add_issue') }}: {{ $topbarCur['name'] }}">
            <i class="fa fa-plus"></i><span>{{ $tt('add_issue') }}</span>
        </a>
        <button type="button" aria-haspopup="true" aria-expanded="false" title="{{ PortalDefinition::trans('add_other') }}" aria-label="{{ PortalDefinition::trans('add_other') }}">
            <i class="fa fa-caret-down"></i>
        </button>
        @else
        <button type="button" aria-haspopup="true" aria-expanded="false">
            <i class="fa fa-plus"></i><span>{{ $tt('add_issue') }}</span><i class="fa fa-caret-down"></i>
        </button>
        @endif
        <div class="pp-top-menu pp-top-menu-r" hidden>
            @forelse($addable as $p)
            {{-- "#new" is the hash the SPA router answers with the create
                 modal; from another page it opens the project on it. --}}
            <a class="pp-top-mi" href="{{ $p['url'] }}#new">
                <i class="fa fa-plus"></i>
                <span class="nm">{{ $p['name'] }}</span>
                @if($p['key'] !== '')<span class="cd">{{ $p['key'] }}</span>@endif
            </a>
            @empty
            <div class="pp-top-none">{{ $tt('no_projects') }}</div>
            @endforelse
        </div>
    </div>
    @endif
    {{-- Button map: settings only under the gear. One menu holds how this user
         gets the notices, the settings of the whole portal (for
         administrators) and the manual. A project's own
         settings are under the gear beside its name. --}}
    <div class="pp-top-dd pp-top-gear">
        <button type="button" aria-haspopup="true" aria-expanded="false" title="{{ PortalDefinition::trans('top_gear_tip') }}">
            <i class="fa fa-cog"></i><span>{{ PortalDefinition::trans('top_gear') }}</span><i class="fa fa-caret-down"></i>
        </button>
        <div class="pp-top-menu pp-top-menu-r" hidden @if(!empty($topbar['notify_by_url'])) data-notify-by="{{ $topbar['notify_by_url'] }}" @endif>
            @if(!empty($topbar['notify_by_url']))
            {{-- S7: a setting (how the notices come), not the list of them - that is Exment's bell --}}
            <div class="pp-top-gh"><i class="fa fa-sliders"></i> {{ PortalDefinition::trans('teams.menu_title') }}</div>
            @foreach($topbar['notify_choices'] as $choice)
            <a class="pp-top-mi pp-notify-by" href="#" data-choice="{{ $choice }}" aria-checked="{{ $topbar['notify_by'] === $choice ? 'true' : 'false' }}" role="menuitemradio">
                <i class="fa {{ $topbar['notify_by'] === $choice ? 'fa-check' : 'fa-fw' }}"></i>
                <span class="nm">{{ PortalDefinition::trans('teams.choice_' . $choice) }}</span>
            </a>
            @endforeach
            @if(!empty($topbar['notify_settings_url']))
            <a class="pp-top-mi" href="{{ $topbar['notify_settings_url'] }}"><i class="fa fa-fw"></i><span class="nm">{{ PortalDefinition::trans('nset.menu') }}</span></a>
            @endif
            @endif
            @if(!empty($topbar['settings_url']))
            <a class="pp-top-mi pp-top-settings" href="{{ $topbar['settings_url'] }}" title="{{ PortalDefinition::trans('global_settings') }}">
                <i class="fa fa-cog"></i><span class="nm">{{ PortalDefinition::trans('global_settings') }}</span>
            </a>
            @endif
            {{-- a click on an issue of a list: over the list (the panel) or the issue's own page; the same switch is in the panel's head --}}
            @if(!empty($topbar['issue_open_url']))
            <a class="pp-top-mi pp-issue-open" href="javascript:void(0);" role="menuitemcheckbox" aria-checked="{{ ($topbar['issue_open'] ?? 'panel') === 'page' ? 'false' : 'true' }}">
                <i class="fa {{ ($topbar['issue_open'] ?? 'panel') === 'page' ? 'fa-fw' : 'fa-check' }}"></i><span class="nm">{{ PortalDefinition::trans('panel.mode_menu') }}</span></a>
            @endif
            {{-- add the portal to the home screen (shown when the browser can) --}}
            @if(empty($topbar['pwa']['off']))
            <a class="pp-top-mi pp-pwa-install" href="javascript:void(0);" hidden><i class="fa fa-mobile"></i><span class="nm">{{ PortalDefinition::trans('pwa.install') }}</span></a>
            @endif
            {{-- Web Push: this browser shows the bells as notices (per person, per browser, opt-in) --}}
            @if(!empty($topbar['push']))
            <a class="pp-top-mi pp-push-toggle" href="javascript:void(0);" role="menuitemcheckbox" aria-checked="false" hidden
               data-key="{{ $topbar['push']['key'] }}" data-url="{{ $topbar['push']['url'] }}"><i class="fa fa-fw"></i><span class="nm">{{ PortalDefinition::trans('push.this_device') }}</span></a>
            @endif
            {{-- the manual of the plugin, in the language of the user --}}
            <a class="pp-top-mi pp-top-manual" href="{{ \App\Plugins\ExmentPM\ManualLink::url() }}" target="_blank" rel="noopener" title="{{ \App\Plugins\ExmentPM\ManualLink::label() }}">
                <i class="fa fa-question-circle"></i><span class="nm">{{ \App\Plugins\ExmentPM\ManualLink::label() }}</span>
            </a>
        </div>
    </div>
    @if(!empty($topbar['settings_url']) && !empty($topbar['upgrade_needed']))
    <a class="pp-top-upgrade" href="{{ $topbar['settings_url'] }}" title="{{ $tt('upgrade_needed_tip') }}">
        <i class="fa fa-exclamation-circle"></i><span>{{ $tt('upgrade_needed') }}</span>
    </a>
    @endif
    </div>
</nav>

@if(!empty($topbar['quick']))
@php
    $quickLang = [];
    foreach (['title', 'add', 'adding', 'title_label', 'to', 'today', 'tomorrow', 'chip_drop', 'choose', 'rep_from', 'save_failed', 'open', 'cannot_save'] as $quickKey) {
        $quickLang[$quickKey] = strval(PortalDefinition::trans('quick.' . $quickKey));
    }
    $quickLang['locale'] = str_replace('_', '-', app()->getLocale());
    $quickLang['today_date'] = \App\Plugins\ExmentPM\PortalTime::today();
@endphp
{{-- the quick add (the button of the bar, or q). The preview under the line is what
     the server read; a part pressed goes back to the title. --}}
<div class="pp-qa" id="pp-qa" hidden role="dialog" aria-modal="true" aria-labelledby="pp-qa-title"
     data-urls="{{ json_encode($topbar['quick']) }}" data-lang="{{ json_encode($quickLang) }}" data-current="{{ $topbar['current'] }}">
    <div class="pp-qa-box">
        <div class="pp-qa-head"><i class="fa fa-bolt"></i><span id="pp-qa-title">{{ PortalDefinition::trans('quick.title') }}</span>
            <button type="button" class="x" aria-label="{{ PortalDefinition::trans('quick.close') }}">&times;</button></div>
        <input class="pp-qa-in" id="pp-qa-in" type="text" autocomplete="off" spellcheck="false" maxlength="500"
               placeholder="{{ PortalDefinition::trans('quick.placeholder') }}" aria-label="{{ PortalDefinition::trans('quick.title') }}">
        <div class="pp-qa-chips" aria-live="polite"></div>
        <div class="pp-qa-asks"></div>
        <div class="pp-qa-sum" hidden></div>
        <div class="pp-qa-msg" role="status"></div>
        <div class="pp-qa-help">{{ PortalDefinition::trans('quick.help') }}<br>{{ PortalDefinition::trans('quick.help_repeat') }}</div>
        <div class="pp-qa-foot">
            <button type="button" class="pp-qa-cancel">{{ PortalDefinition::trans('quick.close') }}</button>
            <button type="button" class="pp-qa-save" disabled>{{ PortalDefinition::trans('quick.add') }}</button>
        </div>
    </div>
</div>
@endif

@php
    // ? : every key of the portal (a key pair in an array is one, then the other)
    $khT = function ($key) { return strval(PortalDefinition::trans($key)); };
    $khPortal = [['/', $khT('kh_search')]];
    if (!empty($topbar['quick'])) {
        $khPortal[] = ['q', $khT('kh_quick')];
        $khPortal[] = [['g', 't'], $khT('kh_go_today')];
        $khPortal[] = [['g', 'u'], $khT('kh_go_upcoming')];
        $khPortal[] = [['g', 'i'], $khT('kh_go_inbox')];
    }
    $khPortal[] = ['?', $khT('kh_help')];
    $khPortal[] = ['Esc', $khT('kh_close')];
    $khIn = $khT('kh_in_project') . ' · ';
    $keyHelp = [
        'title' => $khT('kh_title'),
        'close' => $khT('kh_close'),
        'then' => $khT('kh_then'),
        'groups' => [
            ['t' => $khT('kh_portal'), 'k' => $khPortal],
            ['t' => $khIn . $khT('kh_move'), 'k' => [['h', $khT('tab_home')], ['b', $khT('tab_board')], ['f', $khT('tab_issues')], ['g', $khT('tab_gantt')], ['u', $khT('tab_burndown')], ['w', $khT('tab_wiki')]]],
            ['t' => $khIn . $khT('kh_list'), 'k' => [['a', $khT('add_issue')], ['j k', $khT('kh_updown')], ['o', $khT('kh_open')]]],
            ['t' => $khIn . $khT('kh_issue'), 'k' => [['e', $khT('edit')], ['c', $khT('kh_comment')], ['s', $khT('kh_status')], ['[ ]', $khT('kh_prevnext')]]],
            ['t' => $khIn . $khT('kh_other'), 'k' => [['Ctrl+K', $khT('kh_palette')], ['Ctrl+Enter', $khT('kh_send')]]],
        ],
    ];
@endphp
<div id="pp-tkh-data" hidden data-keys="{{ json_encode($keyHelp, JSON_UNESCAPED_UNICODE) }}"></div>

{{-- Exment's messages for this page (an expired form, a save) and the bar for a request refused as expired (419) --}}
@include(PortalDefinition::view('_flash'))

{{-- what the script of the top bar needs that differs by person and language; the script itself is a cached asset --}}
<script type="application/json" id="pp-topbar-data">@json($topbarData)</script>
{{-- an issue of a list opens over the page (a panel from the right); once per document --}}
<script src="{{ PortalDefinition::assetUrl('panel_script') }}"></script>
<script src="{{ PortalDefinition::assetUrl('topbar_script') }}"></script>
{{-- pjax keeps an already loaded script file from running again: start the bar of this page here
     (once per bar; on a page read whole, the file has done it already) --}}
<script>if (window.PmTopbarBoot) { window.PmTopbarBoot(); }</script>
