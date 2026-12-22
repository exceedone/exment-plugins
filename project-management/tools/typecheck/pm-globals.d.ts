// What the ExmentPM scripts share through window, and the values they keep on elements.
// Used by tsconfig.json of this folder only (the type check); not part of the plugin.

/** jQuery of the Exment page (the scripts use it only where Exment's own widgets need it). */
declare var $: any;
declare var jQuery: any;

interface Window {
    jQuery: any;
    toastr: any;
    /** SheetJS and mammoth, loaded on demand for the Excel and Word previews. */
    XLSX: any;
    mammoth: any;

    // set by one script of ExmentPM, used by another
    PmPortalBoot: any;
    PmPortalScriptSrc: string;
    PmTopbarBoot: any;
    PmIssuePanel: any;
    ppQueue: any;
    /** the request for the issue the address names, started by the page before the script (index.blade.php) */
    __ppEarlyDetails: { key: string; base: string; promise: Promise<any>; startedAt: number } | null;
    ppAvSeen: any;
    ppPrevPm: any;
    ppDateField: any;
    ppDateFieldDestroy: any;
    ppDetailEditing: any;
    ppDockFit: any;
    ppDockOpen: any;
    ppFetchEditForm: any;
    ppIssueField: any;
    ppIssueModal: any;
    ppMakePicker: any;
    ppMdAttach: any;
    ppNavigate: any;
    ppPanelFrameLeave: any;
    ppPanelFrameReady: any;
    ppPanelFrameSaved: any;
    ppPanelFrameWake: any;
    ppPortalKeys: any;
    ppQeDiff: any;
    ppQuickAdd: any;
    ppStMenuFromKey: any;
    ppTaAttach: any;
    ppTopOpenProjects: any;
    openNcreate: any;
    openNedit: any;
    openNeditOverlay: any;
    nedPrewarmCreateForm: any;
    nedPrewarmEditForm: any;
    /** set by ExmentGroupware's mail screen (unsaved changes) */
    gwDirty: any;
    __ppAccentMq: any;
    __ppFileLinks: any;
    __ppInstall: any;
    __ppPv: any;
    __ppPvBound: any;
}

/** Values the scripts keep on an element (bound once, last state ...). */
interface Element {
    _loaded?: any;
    _ppAiRefresh?: any;
    _ppBound?: any;
    _ppBuilt?: any;
    _ppCmtOwner?: any;
    _ppHeadBound?: any;
    _ppMdBadge?: any;
    _ppMdShow?: any;
    _ppSig?: any;
    _ppStickTop?: any;
    _ppWikiShown?: any;
    _qeBound?: any;
    _qeLabel?: any;
    _qePeople?: any;
    _queued?: any;
    _queueTimer?: any;
    _shell?: any;
    _shown?: any;
    _wait?: any;
    _wasOn?: any;
}
