@php($T = [\App\Plugins\ExmentSupportDesk\Lang::class, 't'])
@php($Its = \App\Plugins\ExmentSupportDesk\Its::class)
<div class="sd itsd" id="itsd">
@include($Its::view('_nav'), ['tab' => 'inbox'])
<style>
.itsd .sd-top{margin-bottom:10px}
.d-app{display:grid;grid-template-columns:220px 400px minmax(0,1fr);gap:0;height:var(--d-h,680px);background:var(--sd-box);border:1px solid var(--sd-line);border-radius:var(--sd-radius);box-shadow:var(--sd-shadow);overflow:hidden}
.d-app>*{min-height:0}
.d-app ::-webkit-scrollbar{width:10px;height:10px}
.d-app ::-webkit-scrollbar-thumb{background:var(--sd-line3);border-radius:999px;border:3px solid transparent;background-clip:content-box}
.d-app ::-webkit-scrollbar-thumb:hover{background-color:var(--sd-mute)}
.d-app ::-webkit-scrollbar-track{background:transparent}
/* queues */
.d-queues{background:var(--sd-box2);border-right:1px solid var(--sd-line);display:flex;flex-direction:column;overflow:auto;padding-top:4px}
.d-qhead{padding:12px 18px 5px;font-size:11px;font-weight:700;letter-spacing:.04em;color:var(--sd-faint)}
.d-q{display:flex;align-items:center;gap:10px;height:32px;margin:1px 8px;padding:0 8px 0 10px;border-radius:8px;color:var(--sd-sub);cursor:pointer;user-select:none;font-weight:500;white-space:nowrap;transition:background .1s}
.d-q i.fa{width:16px;text-align:center;color:var(--sd-faint);font-size:13.5px}
.d-q span.n{overflow:hidden;text-overflow:ellipsis}
.d-q:hover{background:var(--sd-hover);color:var(--sd-ink)}
.d-q.on{background:var(--sd-sel);color:var(--sd-accent-ink);font-weight:600}
.d-q.on i.fa{color:var(--sd-accent-ink)}
.sd .d-q:focus-visible{outline:2px solid var(--sd-accent);outline-offset:-2px;border-radius:8px}
.d-q .c{margin-left:auto;min-width:22px;text-align:center;font-size:11.5px;color:var(--sd-sub);border-radius:999px;padding:0 6px;line-height:19px;font-weight:600;font-variant-numeric:tabular-nums}
.d-q .c.zero{color:var(--sd-mute);font-weight:500}
.d-q.on .c{color:var(--sd-accent-ink)}
.d-q .c.hot{background:var(--sd-red);color:#fff}
@media (prefers-color-scheme:dark){.d-q .c.hot{color:#1a0c0d}}
.d-qfoot{margin-top:auto;padding:12px 18px 14px;font-size:11.5px;line-height:1.9;color:var(--sd-faint);border-top:1px solid var(--sd-line)}
.d-qfoot b{color:var(--sd-red)}
/* list */
.d-list{display:flex;flex-direction:column;border-right:1px solid var(--sd-line);min-width:0}
.d-lhead{display:flex;gap:4px;align-items:center;padding:10px 10px 10px 12px;border-bottom:1px solid var(--sd-line)}
.d-search{position:relative;flex:1;min-width:0}
.d-search i{position:absolute;left:11px;top:10px;color:var(--sd-faint);font-size:13px;pointer-events:none}
.sd .d-search input{width:100%;padding-left:32px;padding-right:30px;background-color:var(--sd-box2);border-color:var(--sd-line2);box-shadow:none}
.sd .d-search input:focus{background-color:var(--sd-box);border-color:var(--sd-accent);box-shadow:var(--sd-ring)}
.d-search kbd{position:absolute;right:8px;top:8px;pointer-events:none}
.d-search input:focus+kbd,.d-search input:not(:placeholder-shown)+kbd{display:none}
.itsd kbd{display:inline-block;min-width:18px;text-align:center;border:1px solid var(--sd-line);border-bottom-width:2px;border-radius:5px;padding:1px 5px;font-size:10.5px;line-height:1.3;font-family:inherit;font-weight:600;background:var(--sd-box);color:var(--sd-sub);box-shadow:none}
#d-ftoggle.has{color:var(--sd-accent-ink)!important;background:var(--sd-accent-soft)}
#d-ftoggle b{font-size:11px;font-variant-numeric:tabular-nums}
.d-filters{display:none;padding:12px;border-bottom:1px solid var(--sd-line);background:var(--sd-box2);gap:10px;flex-direction:column}
.d-filters.on{display:flex}
.d-flabel{font-size:11px;font-weight:700;color:var(--sd-faint);margin-bottom:5px}
.d-chips{display:flex;flex-wrap:wrap;gap:5px}
.d-chip{height:26px;padding:0 10px 0 8px;border-radius:999px;border:1px solid var(--sd-line);background:var(--sd-box);font-size:12px;cursor:pointer;color:var(--sd-sub);display:inline-flex;align-items:center;gap:6px;user-select:none;transition:background .1s,border-color .1s}
.d-chip:hover{border-color:var(--sd-line3);color:var(--sd-ink)}
.d-chip.on{border-color:var(--sd-accent);background:var(--sd-accent-soft);color:var(--sd-accent-ink);font-weight:600}
.d-chip.on::after{content:"\f00c";font-family:FontAwesome;font-size:10px;font-weight:normal}
.d-chip b{width:8px;height:8px;border-radius:50%;display:inline-block}
.d-fgrid{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:6px}
.d-fgrid .w{grid-column:1/-1;display:flex;gap:6px}
.sd .d-filters select,.sd .d-filters input{height:30px;font-size:12px;width:100%;min-width:0}
.sd .d-filters .w select{flex:0 0 124px;width:124px}
.d-bulk{display:none;align-items:center;gap:6px;padding:8px 10px 8px 12px;border-bottom:1px solid var(--sd-line);background:var(--sd-accent-soft);font-size:12px;white-space:nowrap}
.d-bulk.on{display:flex}
.d-bulk .cnt{font-weight:600;color:var(--sd-accent-ink)}
.sd .d-bulk select{height:28px;font-size:12px;min-width:0;flex:1 1 0}
.d-meta{display:flex;align-items:center;gap:6px;height:34px;padding:0 8px 0 14px;font-size:12px;color:var(--sd-sub);border-bottom:1px solid var(--sd-line2)}
.d-meta #d-total{font-weight:600;color:var(--sd-ink);overflow:hidden;text-overflow:ellipsis;white-space:nowrap}
.d-meta #d-total small{font-size:12px;font-weight:500;color:var(--sd-faint);margin-left:6px}
.sd .d-meta select{height:26px;font-size:12px;border-color:transparent;background-color:transparent;color:var(--sd-sub);padding-left:6px;box-shadow:none}
.sd .d-meta select:hover{background-color:var(--sd-hover)}
.d-meta .sp{margin-left:auto}
.sd #d-qsel{display:none}
.d-qgroup{padding:0 10px 6px}.d-qgroup select{width:100%}
.d-prog{display:flex;align-items:center;gap:6px;margin:4px 0 0}.d-prog .bar{flex:1;height:6px;border-radius:3px;background:var(--sd-line,#e3e7ec);overflow:hidden}.d-prog .bar span{display:block;height:100%;background:var(--sd-accent,#3b82f6)}.d-prog small{color:var(--sd-mute,#6b7785)}
.d-items{flex:1;overflow:auto}
.d-item{position:relative;display:flex;gap:11px;padding:11px 12px 11px 14px;border-bottom:1px solid var(--sd-line2);cursor:pointer;transition:background .08s}
.d-item:hover{background:var(--sd-hover)}
.d-item.sel{background:var(--sd-sel)}
.d-item.sel::before{content:"";position:absolute;left:0;top:0;bottom:0;width:3px;background:var(--sd-accent)}
.sd .d-item:focus-visible{outline:2px solid var(--sd-accent);outline-offset:-2px;border-radius:0}
.sd .d-item .ck{position:absolute;left:23px;top:20px;opacity:0;z-index:1}
.d-item:hover .ck,.d-items.bulking .d-item .ck,.sd .d-item .ck:focus-visible,.sd .d-item .ck:checked{opacity:1}
.d-item:hover>.d-av,.d-items.bulking .d-item>.d-av{visibility:hidden}
@media (hover:none){.d-items:not(.bulking) .d-item>.d-av{visibility:visible}.d-items:not(.bulking) .d-item .ck{opacity:0}}
.d-av{flex:0 0 32px;width:32px;height:32px;border-radius:50%;display:grid;place-items:center;color:#fff;font-weight:700;font-size:12px;letter-spacing:0;line-height:1;overflow:hidden;white-space:nowrap}
.d-av.s{flex-basis:20px;width:20px;height:20px;font-size:9.5px}
.d-av.l{flex-basis:38px;width:38px;height:38px;font-size:14px}
.d-av.none{background:transparent;border:1px dashed var(--sd-line3);color:var(--sd-mute)}
.d-im{flex:1;min-width:0}
.d-r1{display:flex;align-items:baseline;gap:6px;font-size:12px;color:var(--sd-sub);min-width:0;line-height:1.4}
.d-r1 .who{font-weight:600;color:var(--sd-ink);overflow:hidden;text-overflow:ellipsis;white-space:nowrap;flex:0 1 auto}
.d-r1 .org{overflow:hidden;text-overflow:ellipsis;white-space:nowrap;flex:0 9999 auto;min-width:0}
.d-r1 .org::before{content:"· "}
.d-r1 .t{margin-left:auto;white-space:nowrap;color:var(--sd-faint);font-size:11.5px;font-variant-numeric:tabular-nums;padding-left:6px}
.d-subj{font-size:13.5px;font-weight:600;margin:2px 0 1px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;color:var(--sd-ink)}
.d-item.unread .d-subj{font-weight:700}
.d-item.unread .d-subj::before{content:"";display:inline-block;width:7px;height:7px;border-radius:50%;background:var(--sd-accent);margin-right:6px;vertical-align:2px}
.d-item.unread .d-r1 .t{color:var(--sd-accent-ink);font-weight:600}
.d-prev{font-size:12px;color:var(--sd-sub);overflow:hidden;text-overflow:ellipsis;white-space:nowrap}
.d-prev .k{color:var(--sd-faint);font-variant-numeric:tabular-nums}
.d-r4{display:flex;align-items:center;gap:5px;margin-top:7px;min-width:0}
.d-r4 .chips{display:flex;align-items:center;gap:5px;flex:1;min-width:0;overflow:hidden;height:21px;flex-wrap:wrap}
.d-r4 .who2{flex:0 0 auto;display:inline-flex}
.d-empty{display:grid;place-items:center;height:100%;color:var(--sd-sub);text-align:center;padding:30px}
.d-empty i.big{width:56px;height:56px;border-radius:16px;display:grid;place-items:center;margin:0 auto 12px;font-size:24px;color:var(--sd-accent-ink);background:var(--sd-accent-soft)}
.d-empty b{display:block;font-size:14px;color:var(--sd-ink);margin-bottom:2px}
.d-lfoot{display:flex;align-items:center;justify-content:space-between;gap:6px;padding:7px 10px;border-top:1px solid var(--sd-line);font-size:12px;color:var(--sd-sub);font-variant-numeric:tabular-nums}
/* detail */
.d-detail{display:flex;flex-direction:column;min-width:0;background:var(--sd-bg)}
.d-dhead{padding:12px 14px 14px 20px;background:var(--sd-box);border-bottom:1px solid var(--sd-line)}
.d-crumb{display:flex;align-items:center;gap:8px;font-size:12px;color:var(--sd-sub);min-height:28px}
.d-crumb .no{font-family:ui-monospace,SFMono-Regular,Menlo,Consolas,monospace;font-size:11.5px;font-weight:600;color:var(--sd-sub);background:var(--sd-line2);border-radius:5px;padding:2px 7px;white-space:nowrap}
.d-crumb .m{overflow:hidden;text-overflow:ellipsis;white-space:nowrap;min-width:0}
.d-crumb .acts{margin-left:auto;display:flex;gap:2px;flex:0 0 auto}
.d-title{font-size:19px;font-weight:700;margin:4px 0 10px;line-height:1.4;word-break:break-word;letter-spacing:.005em}
.d-chips2{display:flex;flex-wrap:wrap;gap:6px;align-items:center}
.d-chips2 .sd-badge{height:23px;font-size:12px;padding:0 9px}
.d-chips2 .from{display:inline-flex;align-items:center;gap:6px;margin-left:4px;color:var(--sd-sub);font-size:12.5px;min-width:0;word-break:break-all}
.d-chips2 .from b{color:var(--sd-ink);font-weight:600}
.d-body{flex:1;min-height:0;display:grid;grid-template-columns:minmax(0,1fr) 312px}
.d-body.noside{grid-template-columns:minmax(0,1fr) 0}
.d-main{display:flex;flex-direction:column;min-height:0;min-width:0}
.d-thread{flex:1;overflow:auto;padding:18px 20px 8px}
.d-msg{display:flex;gap:11px;margin:0 auto 14px;max-width:860px}
.d-msg>.d-av{margin-top:2px}
.d-bubble{flex:1;min-width:0;background:var(--sd-box);border:1px solid var(--sd-line);border-radius:4px 12px 12px 12px;padding:10px 14px 12px;box-shadow:var(--sd-shadow)}
.d-msg.reply .d-bubble{border-color:color-mix(in srgb,var(--sd-accent) 28%,var(--sd-line));background:color-mix(in srgb,var(--sd-accent) 5%,var(--sd-box))}
.d-msg.note .d-bubble{background:var(--sd-note);border-color:var(--sd-note-line);box-shadow:none}
.d-mh{display:flex;flex-wrap:wrap;align-items:center;gap:3px 8px;font-size:12px;color:var(--sd-sub);margin-bottom:5px}
.d-mh b{color:var(--sd-ink);font-size:13px;font-weight:600}
.d-mh .kind{display:inline-flex;align-items:center;gap:4px;font-weight:600;font-size:11.5px;color:var(--sd-sub)}
.d-msg.note .d-mh .kind{color:var(--sd-note-ink)}
.d-msg.reply .d-mh .kind{color:var(--sd-accent-ink)}
.d-mh .bad{color:var(--sd-red);font-weight:600}
.d-mh .t{margin-left:auto;color:var(--sd-faint);font-size:11.5px;font-variant-numeric:tabular-nums}
.d-mb{white-space:pre-wrap;word-break:break-word;line-height:1.7;font-size:13.5px}
.d-mf{display:inline-flex;align-items:center;gap:6px;margin-top:10px;padding:4px 10px;border:1px solid var(--sd-line);border-radius:7px;font-size:12px;color:var(--sd-sub);background:var(--sd-box);max-width:100%;word-break:break-all}
.d-sys{display:flex;align-items:center;gap:10px;margin:0 auto 14px;max-width:860px;font-size:11.5px;color:var(--sd-faint);text-align:center}
.d-sys::before,.d-sys::after{content:"";flex:1;min-width:12px;height:1px;background:var(--sd-line)}
.d-sys span{flex:0 1 auto;min-width:0}
.d-sys b{color:var(--sd-red)}
.d-banner{display:flex;gap:9px;align-items:flex-start;margin:12px 20px 0;padding:9px 13px;border-radius:10px;font-size:12.5px;line-height:1.6}
.d-banner>i.fa{margin-top:3px}
.d-banner.red{background:var(--sd-err-bg);color:var(--sd-err-ink);border:1px solid var(--sd-err-line)}
.d-banner.amber{background:var(--sd-warn-bg);color:var(--sd-warn-ink);border:1px solid var(--sd-warn-line)}
/* composer */
.d-comp{margin:4px 20px 16px;background:var(--sd-box);border:1px solid var(--sd-line3);border-radius:12px;box-shadow:var(--sd-shadow-m);overflow:hidden;transition:border-color .12s,box-shadow .12s}
.d-comp:focus-within{border-color:var(--sd-accent);box-shadow:var(--sd-ring),var(--sd-shadow-m)}
.d-comp.note{border-color:var(--sd-note-line);background:var(--sd-note)}
.d-comp.note:focus-within{border-color:var(--sd-amber);box-shadow:0 0 0 3px color-mix(in srgb,var(--sd-amber) 28%,transparent),var(--sd-shadow-m)}
.d-ctabs{display:flex;align-items:center;gap:2px;padding:6px 10px 0 6px;border-bottom:1px solid var(--sd-line2)}
.d-comp.note .d-ctabs,.d-comp.note .d-ctools{border-color:var(--sd-note-line)}
.d-ctab{display:inline-flex;align-items:center;gap:6px;padding:7px 12px 8px;margin-bottom:-1px;cursor:pointer;color:var(--sd-sub);font-weight:600;font-size:12.5px;border-bottom:2px solid transparent;white-space:nowrap;user-select:none}
.d-ctab:hover{color:var(--sd-ink)}
.d-ctab.on{color:var(--sd-accent-ink);border-bottom-color:var(--sd-accent)}
.d-comp.note .d-ctab.on{color:var(--sd-note-ink);border-bottom-color:var(--sd-amber)}
.sd .d-ctab:focus-visible{outline:2px solid var(--sd-accent);outline-offset:-2px}
.sd .d-ctabs select{margin:0 0 5px auto;height:26px;font-size:12px;max-width:170px;min-width:0;border-color:transparent;background-color:transparent;box-shadow:none;color:var(--sd-sub)}
.sd .d-ctabs select:hover{background-color:var(--sd-hover)}
.d-ctools .d-hint{white-space:nowrap;margin-left:6px}
.d-sys span{text-wrap:balance}
.d-to{font-size:12px;color:var(--sd-sub);padding:8px 14px 0;display:flex;align-items:center;gap:6px;flex-wrap:wrap}
.d-to b{color:var(--sd-ink);font-weight:600;margin-right:8px;word-break:break-all}
.d-to .warn{color:var(--sd-err-ink)}
.sd .d-to input{height:24px;font-size:12px;flex:1 1 90px;width:auto;max-width:220px;min-width:0;border-color:transparent;background-color:var(--sd-box2);box-shadow:none;padding:0 8px}
.sd .d-to input:focus{border-color:var(--sd-accent)}
.sd .d-comp textarea{display:block;border:0;box-shadow:none;border-radius:0;min-height:92px;max-height:320px;padding:10px 14px;background:transparent;font-size:13.5px}
.d-ctools{display:flex;align-items:center;gap:6px;padding:8px 10px;border-top:1px solid var(--sd-line2);flex-wrap:wrap}
.sd .d-ctools select,.sd .d-ctools input{height:30px;font-size:12px}
.d-min{position:relative;display:inline-flex;align-items:center}
.d-min i{position:absolute;left:9px;color:var(--sd-faint);font-size:12px;pointer-events:none}
.sd .d-min input{width:76px;padding-left:26px;padding-right:4px}
.d-ctools .send{margin-left:auto;display:flex;gap:6px;align-items:center}
.sd .d-ctools .send select{max-width:160px}
.d-hint{font-size:11px;color:var(--sd-faint)}
/* side */
.d-side{border-left:1px solid var(--sd-line);background:var(--sd-box);overflow:auto;min-width:0}
.d-body.noside .d-side{display:none}
.d-sec{padding:14px 16px;border-bottom:1px solid var(--sd-line2)}
.d-sec:last-child{border-bottom:0}
.d-sec h4{font-size:11.5px;font-weight:700;letter-spacing:.02em;color:var(--sd-sub);margin:0 0 10px;display:flex;align-items:center;gap:7px}
.d-sec h4 i.fa{color:var(--sd-faint);width:14px;text-align:center}
.d-field{display:grid;grid-template-columns:72px minmax(0,1fr);align-items:center;gap:6px;margin-bottom:4px}
.d-field label{font-size:12px;color:var(--sd-sub)}
.sd .d-field select,.sd .d-field input{height:30px;font-size:12.5px;width:100%;border-color:transparent;background-color:var(--sd-box2);box-shadow:none}
.sd .d-field select:hover,.sd .d-field input:hover{border-color:var(--sd-line3)}
.sd .d-field select:focus,.sd .d-field input:focus{border-color:var(--sd-accent);background-color:var(--sd-box);box-shadow:var(--sd-ring)}
.sd .d-switch{display:flex;cursor:pointer;align-items:center;justify-content:space-between;gap:10px;font-size:12.5px;margin:10px 0 0}
.d-tg{position:relative;width:34px;height:20px;flex:0 0 34px}
.d-tg input{opacity:0;width:0;height:0;position:absolute}
.d-tg span{position:absolute;inset:0;background:var(--sd-line3);border-radius:999px;cursor:pointer;transition:background .15s}
.d-tg span::after{content:"";position:absolute;left:2px;top:2px;width:16px;height:16px;border-radius:50%;background:#fff;box-shadow:0 1px 2px rgba(0,0,0,.3);transition:transform .15s}
.d-tg input:checked+span{background:var(--sd-accent)}
.d-tg input:checked+span::after{transform:translateX(14px)}
.d-tg input:focus-visible+span{box-shadow:var(--sd-ring)}
.d-time{margin-top:12px;padding-top:10px;border-top:1px dashed var(--sd-line);display:flex;justify-content:space-between;font-size:12px;color:var(--sd-sub)}
.d-time b{color:var(--sd-ink);font-variant-numeric:tabular-nums}
.d-slab{display:flex;justify-content:space-between;align-items:baseline;gap:8px;font-size:12.5px;margin:0 0 2px}
.d-slab b{font-weight:600;font-variant-numeric:tabular-nums;text-align:right}
.d-slab+.sd-sub{margin-bottom:10px;font-variant-numeric:tabular-nums}
.d-cust{display:flex;gap:10px;align-items:center}
.d-cust b{font-size:13px}
.d-kn a{display:block;padding:7px 8px;margin:0 -8px;border-radius:7px;color:var(--sd-ink);text-decoration:none!important;font-size:12.5px;font-weight:500;line-height:1.5}
.d-kn a:hover{background:var(--sd-hover)}
.d-kn small{color:var(--sd-sub);font-size:11.5px;font-weight:400;overflow:hidden;display:-webkit-box;-webkit-line-clamp:2;-webkit-box-orient:vertical}
.sd .d-kn input{width:100%;height:30px;margin-bottom:4px;font-size:12.5px}
.d-rel a{display:flex;gap:8px;align-items:center;padding:5px 8px;margin:0 -8px;border-radius:7px;font-size:12.5px;color:var(--sd-ink);text-decoration:none!important;min-width:0}
.d-rel a:hover{background:var(--sd-hover)}
.d-rel a span.s{overflow:hidden;text-overflow:ellipsis;white-space:nowrap;min-width:0}
.d-files a{display:flex;gap:8px;align-items:baseline;padding:4px 0;font-size:12.5px;word-break:break-all}
.d-log{margin-top:10px;font-size:11.5px;color:var(--sd-sub);line-height:1.8}
.d-log b{display:block;color:var(--sd-ink);font-size:11.5px}
.d-toast{position:fixed;right:22px;bottom:22px;z-index:2000;display:flex;flex-direction:column;gap:8px;align-items:flex-end}
.d-toast div{display:flex;align-items:center;gap:9px;background:var(--sd-toast);color:#fff;padding:10px 14px;border-radius:10px;box-shadow:var(--sd-shadow-l);font-size:13px;max-width:380px;animation:dIn .18s ease-out}
.d-toast div::before{content:"\f058";font-family:FontAwesome;color:#6ee7a8}
.d-toast div.err{background:#b4232a}
.d-toast div.err::before{content:"\f06a";color:#fff}
@keyframes dIn{from{transform:translateY(8px);opacity:0}to{transform:none;opacity:1}}
.d-skel{height:12px;border-radius:6px;background:linear-gradient(90deg,var(--sd-line2),var(--sd-hover),var(--sd-line2));background-size:200% 100%;animation:dSk 1.2s infinite;margin:8px 0}
@keyframes dSk{to{background-position:-200% 0}}
.d-help{position:fixed;inset:0;background:rgba(10,15,25,.5);z-index:2100;display:none;place-items:center;padding:16px}
.d-help.on{display:grid}
.d-help>div{background:var(--sd-box);border:1px solid var(--sd-line);border-radius:14px;padding:20px 22px 16px;width:min(400px,100%);box-shadow:var(--sd-shadow-l)}
.d-help h3{margin:0 0 10px;font-size:15px;font-weight:700}
.d-help table{width:100%;border-collapse:collapse}
.d-help table td{padding:7px 0;border-bottom:1px solid var(--sd-line2);font-size:13px}
.d-help table tr:last-child td{border-bottom:0}
.d-help table td:first-child{width:130px;white-space:nowrap;color:var(--sd-faint)}
.d-back{display:none}
/* Layout follows the room the desk really has (Exment's menu takes its share), not the window. */
.d-wrap{container:itsdesk/inline-size}
.d-detail{container:itsdetail/inline-size}
@container itsdetail (max-width:660px){.d-body{display:block;overflow:auto}.d-body.noside{display:block}.d-main{min-height:100%}.d-side{border-left:0;border-top:1px solid var(--sd-line)}}
@container itsdetail (max-width:900px){.d-ctools .d-hint{display:none}}
@container itsdesk (max-width:1260px){.d-app{grid-template-columns:200px 344px minmax(0,1fr)}}
@container itsdesk (max-width:900px){.d-app{grid-template-columns:330px minmax(0,1fr)}.d-queues{display:none}.sd #d-qsel{display:block;font-weight:600;color:var(--sd-ink);max-width:150px}.d-meta #d-total b{display:none}.d-meta #d-total small{margin-left:0}.d-meta{padding-left:8px}}
@container itsdesk (max-width:700px){.d-app{grid-template-columns:minmax(0,1fr)}.d-detail{display:none}.d-app.opened .d-list{display:none}.d-app.opened .d-detail{display:flex}.d-back{display:inline-flex}.d-dhead{padding-left:12px}.d-thread{padding:14px 12px 6px}.d-comp{margin:4px 12px 12px}.d-banner{margin:10px 12px 0}.d-title{font-size:17px}.sd .d-item .ck{display:none}}
@media (max-width:700px){.d-toast{right:12px;left:12px;bottom:12px}}
</style>

<div class="d-wrap"><div class="d-app" id="d-app">
    <aside class="d-queues" aria-label="{{ $T('v_desk.boxes') }}">
        <div class="d-qhead">{{ $T('v_desk.boxes') }}</div>
        <div class="d-qgroup"><select id="d-group" aria-label="{{ $T('v_desk.box_group') }}"></select></div>
        <div class="d-qhead">{{ $T('v_desk.lists') }}</div>
        <div id="d-qlist"></div>
        <div class="d-qfoot" id="d-qfoot"></div>
    </aside>

    <section class="d-list" aria-label="{{ $T('v_desk.ticket_list') }}">
        <div class="d-lhead">
            <div class="d-search"><i class="fa fa-search" aria-hidden="true"></i><input type="search" id="d-kw" placeholder="{{ $T('v_desk.subject_body_messages_mail_number') }}" aria-label="{{ $T('v_desk.search_tickets') }}" autocomplete="off"><kbd aria-hidden="true">/</kbd></div>
            <button type="button" class="sd-btn small ghost" id="d-ftoggle" title="{{ $T('v_desk.filters') }}" aria-label="{{ $T('v_desk.filters') }}" aria-expanded="false" aria-controls="d-filters"><i class="fa fa-sliders"></i></button>
            <button type="button" class="sd-btn small ghost icon" id="d-reload" title="{{ $T('v_desk.refresh') }}" aria-label="{{ $T('v_desk.refresh') }}"><i class="fa fa-refresh" aria-hidden="true"></i></button>
        </div>
        <div class="d-filters" id="d-filters">
            <div><div class="d-flabel">{{ $T('v_desk.status') }}</div><div class="d-chips" id="d-fstatus"></div></div>
            <div><div class="d-flabel">{{ $T('v_desk.priority') }}</div><div class="d-chips" id="d-fprio"></div></div>
            <div class="d-fgrid">
                <select id="d-fassignee" aria-label="{{ $T('v_desk.assignee') }}"></select>
                <select id="d-fcustomer" aria-label="{{ $T('v_desk.customers') }}"></select>
                <select id="d-fcategory" aria-label="{{ $T('v_desk.category') }}" class="w"></select>
                <div class="w">
                    <input type="text" id="d-ftags" placeholder="{{ $T('v_desk.tags_comma_separated') }}" aria-label="{{ $T('v_desk.tags') }}">
                    <select id="d-ftagmode" aria-label="{{ $T('v_desk.how_tags_match') }}"><option value="and">{{ $T('v_desk.all_of_them') }}</option><option value="or">{{ $T('v_desk.any_of_them') }}</option></select>
                </div>
            </div>
            <div><button type="button" class="sd-btn small ghost" id="d-fclear"><i class="fa fa-times" aria-hidden="true"></i>{{ $T('v_desk.clear') }}</button></div>
        </div>
        <div class="d-bulk" id="d-bulk">
            <span class="cnt"><b id="d-bcount"></b> {{ $T('v_desk.selected') }}</span>
            <select id="d-baction" aria-label="{{ $T('v_desk.field_to_change') }}"><option value="status">{{ $T('v_desk.status') }}</option><option value="priority">{{ $T('v_desk.priority') }}</option><option value="assignee">{{ $T('v_desk.assignee') }}</option></select>
            <span>{{ $T('v_desk.x') }}</span>
            <select id="d-bvalue" aria-label="{{ $T('v_desk.new_value') }}"></select>
            <button type="button" class="sd-btn small primary" id="d-bapply">{{ $T('v_desk.change') }}</button>
            <button type="button" class="sd-btn small ghost" id="d-bcancel">{{ $T('v_desk.cancel') }}</button>
        </div>
        <div class="d-meta"><select id="d-qsel" aria-label="{{ $T('v_desk.lists') }}"></select><span id="d-total"></span><span class="sp"></span>
            <select id="d-sort" aria-label="{{ $T('v_desk.sort') }}"><option value="due">{{ $T('v_desk.due_soonest') }}</option><option value="priority">{{ $T('v_desk.by_priority') }}</option><option value="new">{{ $T('v_desk.newest') }}</option><option value="old">{{ $T('v_desk.oldest') }}</option><option value="updated">{{ $T('v_desk.recently_updated') }}</option></select>
        </div>
        <div class="d-items" id="d-items"></div>
        <div class="d-lfoot"><button type="button" class="sd-btn small icon" id="d-prev" aria-label="{{ $T('v_desk.previous_page') }}" title="{{ $T('v_desk.previous_page') }}"><i class="fa fa-chevron-left" aria-hidden="true"></i></button><span id="d-page"></span><button type="button" class="sd-btn small icon" id="d-next" aria-label="{{ $T('v_desk.next_page') }}" title="{{ $T('v_desk.next_page') }}"><i class="fa fa-chevron-right" aria-hidden="true"></i></button></div>
    </section>

    <section class="d-detail" id="d-detail" aria-label="{{ $T('v_desk.tickets') }}">
        <div class="d-empty"><div><i class="fa fa-comments-o big" aria-hidden="true"></i><b>{{ $T('v_desk.select_a_ticket') }}</b><div class="d-hint" style="margin-top:10px"><kbd>J</kbd> <kbd>K</kbd> {{ $T('v_desk.to_move') }} <kbd>?</kbd> {{ $T('v_desk.for_shortcuts') }}</div></div></div>
    </section>
</div>
</div>
<div class="d-toast" id="d-toast" role="status" aria-live="polite"></div>
<div class="d-help" id="d-help" role="dialog" aria-modal="true" aria-labelledby="d-help-t"><div>
    <h3 id="d-help-t">{{ $T('v_desk.keyboard_shortcuts') }}</h3>
    <table>
        <tr><td><kbd>J</kbd> / <kbd>K</kbd></td><td>{{ $T('v_desk.next_previous_ticket') }}</td></tr>
        <tr><td><kbd>/</kbd></td><td>{{ $T('v_desk.search') }}</td></tr>
        <tr><td><kbd>R</kbd></td><td>{{ $T('v_desk.reply_to_customer') }}</td></tr>
        <tr><td><kbd>N</kbd></td><td>{{ $T('v_desk.internal_note') }}</td></tr>
        <tr><td><kbd>Ctrl</kbd> + <kbd>Enter</kbd></td><td>{{ $T('v_desk.send') }}</td></tr>
        <tr><td><kbd>A</kbd></td><td>{{ $T('v_desk.assign_to_me') }}</td></tr>
        <tr><td><kbd>E</kbd></td><td>{{ $T('v_desk.resolve') }}</td></tr>
        <tr><td><kbd>\</kbd></td><td>{{ $T('v_desk.show_hide_the_right_panel') }}</td></tr>
        <tr><td><kbd>Esc</kbd></td><td>{{ $T('v_desk.close_leave_the_input') }}</td></tr>
    </table>
    <div style="text-align:right;margin-top:12px"><button type="button" class="sd-btn small" onclick="document.getElementById('d-help').classList.remove('on')">{{ $T('v_desk.close') }}</button></div>
</div></div>
</div>
<script>
var SDL = @json(\App\Plugins\ExmentSupportDesk\Lang::group('js_desk'));
(function () {
'use strict';
var root = document.getElementById('itsd');
if (!root || root.dataset.ready) { return; }
root.dataset.ready = '1';

var B = @json($boot);
var CSRF = @json(csrf_token());
var S = { group: B.group || '', queue: B.queue, page: 1, items: [], counts: {}, sel: null, ticket: null, f: { status: [], priority: [], assignee: '', customer: (B.filter || {}).customer || '', category: (B.filter || {}).category || '', tags: '', tag_mode: 'and', kw: '', sort: 'due' }, checked: {}, kind: 'reply', side: true, loading: false };
try { S.side = localStorage.getItem('sd_side') !== '0'; } catch (e) {}

var $ = function (id) { return document.getElementById(id); };
var app = $('d-app');
var QICON = { todo: 'fa-inbox', mine: 'fa-user', unassigned: 'fa-user-plus', replied: 'fa-reply', sla: 'fa-clock-o', pending: 'fa-hourglass-half', on_hold: 'fa-pause-circle', alerts: 'fa-bell', inquiries: 'fa-question-circle', quotes: 'fa-file-text-o', trials: 'fa-key', resolved: 'fa-check-circle', closed: 'fa-archive', all: 'fa-list' };
var KIND = { customer: SDL['from_customer'], reply: SDL['reply_to_customer'], note: SDL['internal_note'], system: SDL['system'] };
var KICON = { reply: 'fa-reply', note: 'fa-lock' };
var PALETTE = ['#4f6bed', '#7c5cf0', '#e5484d', '#30a46c', '#f08c2b', '#0ea5a4', '#d6409f', '#3e8bea', '#8e4ec6', '#c2701b'];

function esc(s) { return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]; }); }
function u(name, id) { return B.url[name].replace('__ID__', id); }
function hue(s) { var h = 0; s = String(s || '?'); for (var i = 0; i < s.length; i++) { h = (h * 31 + s.charCodeAt(i)) >>> 0; } return PALETTE[h % PALETTE.length]; }
function initials(s) { s = String(s || '?').trim(); if (!s) { return '?'; } if (/^[\x00-\x7F]/.test(s)) { var p = s.split(/[\s@._-]+/).filter(Boolean); return ((p[0] || '?')[0] + ((p[1] || '')[0] || '')).toUpperCase(); } return s.replace(/\s/g, '').slice(0, 2); }
function av(name, cls) { return '<span class="d-av ' + (cls || '') + '" style="background:' + hue(name) + '">' + esc(initials(name)) + '</span>'; }
var CHICON = { monitor: ['fa-bell', '#e5484d', SDL['monitoring']], asset: ['fa-desktop', '#0ea5a4', SDL['it_assets']], chat: ['fa-comments', '#2563c9', SDL['chat']] };
function avFor(channel, name, cls) { var c = CHICON[channel]; return c ? '<span class="d-av ' + (cls || '') + '" style="background:' + c[1] + '"><i class="fa ' + c[0] + '"></i></span>' : av(name, cls); }
function rel(iso) {
    if (!iso) { return ''; }
    var d = new Date(iso), s = (Date.now() - d.getTime()) / 1000;
    if (s < 60) { return SDL['just_now']; } if (s < 3600) { return Math.floor(s / 60) + SDL['min_ago']; } if (s < 86400) { return Math.floor(s / 3600) + SDL['h_ago']; }
    if (s < 86400 * 7) { return Math.floor(s / 86400) + SDL['d_ago']; }
    return (d.getMonth() + 1) + '/' + d.getDate();
}
function fmt(iso) { if (!iso) { return ''; } var d = new Date(String(iso).replace(' ', 'T')); if (isNaN(d)) { return iso; } var p = function (n) { return ('0' + n).slice(-2); }; return d.getFullYear() + '/' + p(d.getMonth() + 1) + '/' + p(d.getDate()) + ' ' + p(d.getHours()) + ':' + p(d.getMinutes()); }
// Badges: a tinted chip with a word in it. --c is the color; the look (and contrast) comes from the stylesheet.
function pill(text, color) { return '<span class="sd-badge" style="--c:' + color + '"><span class="dot"></span>' + esc(text) + '</span>'; }
function soft(text, color, icon, title) { return '<span class="sd-badge" style="--c:' + color + '"' + (title ? ' title="' + esc(title) + '"' : '') + '>' + (icon ? '<i class="fa ' + icon + '" aria-hidden="true"></i>' : '') + esc(text) + '</span>'; }
var PRIO_ICON = { urgent: 'fa-exclamation-circle', high: 'fa-arrow-up', normal: 'fa-minus', low: 'fa-arrow-down' };
function prio(p, withWord) { return soft((withWord ? SDL['priority_3'] : '') + (B.priorities[p] || p), B.priorityColors[p] || '#888', PRIO_ICON[p] || 'fa-minus', SDL['priority_2'] + (B.priorities[p] || p)); }
// the end of an encrypted field: empty, the masked value behind it
function masked(s) { return '" placeholder="' + esc(s) + '"'; }
function toast(msg, err) { var t = document.createElement('div'); if (err) { t.className = 'err'; } t.textContent = msg; $('d-toast').appendChild(t); setTimeout(function () { t.remove(); }, err ? 6000 : 3200); }
function opts(map, sel, blank) { var h = blank != null ? '<option value="">' + esc(blank) + '</option>' : ''; Object.keys(map).forEach(function (k) { h += '<option value="' + esc(k) + '"' + (String(sel) === String(k) ? ' selected' : '') + '>' + esc(map[k]) + '</option>'; }); return h; }

function api(url, data) {
    var o = { headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json', 'X-CSRF-TOKEN': CSRF }, credentials: 'same-origin' };
    if (data) { o.method = 'POST'; var fd = data instanceof FormData ? data : new FormData(); if (!(data instanceof FormData)) { Object.keys(data).forEach(function (k) { var v = data[k]; if (Array.isArray(v)) { v.forEach(function (x) { fd.append(k + '[]', x); }); } else { fd.append(k, v == null ? '' : v); } }); } fd.append('_token', CSRF); o.body = fd; }
    return fetch(url, o).then(function (r) { return r.json().catch(function () { return { ok: false, message: SDL['could_not_read_the_server'] + r.status + SDL['x_13'] }; }).then(function (j) { j._status = r.status; return j; }); });
}

// ---- sizing: the app fills the window below Exment's header -------------
function fit() { var top = app.getBoundingClientRect().top + window.scrollY; app.style.setProperty('--d-h', Math.max(480, window.innerHeight - (top - window.scrollY) - 18) + 'px'); }
window.addEventListener('resize', fit); fit(); setTimeout(fit, 300);

// ---- queues -------------------------------------------------------------
function renderQueues() {
    var h = '', sel = '';
    Object.keys(B.queues).forEach(function (q) {
        var n = S.counts[q];
        var hot = (q === 'sla' || q === 'replied' || q === 'unassigned') && n > 0;
        if (q === 'inquiries') { h += '<div class="d-qhead">' + esc(SDL['request_kind']) + '</div>'; }
        h += '<div class="d-q' + (S.queue === q ? ' on' : '') + '" data-q="' + q + '" role="button" tabindex="0"' + (S.queue === q ? ' aria-current="true"' : '') + '><i class="fa ' + (QICON[q] || 'fa-circle-o') + '" aria-hidden="true"></i><span class="n">' + esc(B.queues[q]) + '</span>' + (n != null ? '<span class="c' + (hot ? ' hot' : (n ? '' : ' zero')) + '">' + n + '</span>' : '') + '</div>';
        if (q === 'trials') { h += SDL['status_2']; }
        sel += '<option value="' + q + '"' + (S.queue === q ? ' selected' : '') + '>' + esc(B.queues[q]) + (n != null ? SDL['x_14'] + n + SDL['x_13'] : '') + '</option>';
    });
    var hadFocus = document.activeElement && document.activeElement.classList.contains('d-q') ? document.activeElement.dataset.q : null;
    $('d-qlist').innerHTML = h;
    if (hadFocus) { var again = $('d-qlist').querySelector('[data-q="' + hadFocus + '"]'); if (again) { again.focus(); } }
    if (document.activeElement !== $('d-qsel')) { $('d-qsel').innerHTML = sel; }
    var st = B.state;
    $('d-qfoot').innerHTML = '<div><span class="sd-dot ' + (st.imap_error ? 'err' : (st.imap_on ? 'on' : '')) + SDL['aria_hidden_true_mail_intake'] + (st.imap_error ? SDL['error'] : (st.imap_on ? SDL['on'] : SDL['off'])) + SDL['automation'] + esc(st.batch_at ? rel(st.batch_at.replace(' ', 'T')) : SDL['not_yet']) + '</div>';
}
// a list by kind has the answered ones too: the newest first, not the nearest limit
function isKind(q) { return (B.kindQueues || []).indexOf(q) >= 0; }
if (isKind(S.queue)) { S.f.sort = 'new'; }
function pickQueue(q) { if (isKind(q) !== isKind(S.queue)) { S.f.sort = isKind(q) ? 'new' : 'due'; } S.queue = q; S.page = 1; S.checked = {}; renderBulk(); load(); }
(function () {
    var g = $('d-group');
    if (!g) { return; }
    g.innerHTML = SDL['all_boxes'] + Object.keys(B.groups || {}).map(function (k) { return '<option value="' + k + '"' + (S.group === k ? ' selected' : '') + '>' + esc(B.groups[k]) + '</option>'; }).join('');
    g.onchange = function () { S.group = g.value; S.page = 1; load(); };
})();
$('d-qlist').addEventListener('click', function (e) { var q = e.target.closest('.d-q'); if (!q) { return; } pickQueue(q.dataset.q); });
$('d-qsel').onchange = function () { pickQueue(this.value); };

// ---- filters ------------------------------------------------------------
function renderFilters() {
    var chips = function (map, colors, key) { return Object.keys(map).map(function (k) { var on = S.f[key].indexOf(k) >= 0; return '<span class="d-chip' + (on ? ' on' : '') + '" data-k="' + key + '" data-v="' + k + '" role="button" tabindex="0" aria-pressed="' + (on ? 'true' : 'false') + '"><b style="background:' + colors[k] + '"></b>' + esc(map[k]) + '</span>'; }).join(''); };
    $('d-fstatus').innerHTML = chips(B.statuses, B.statusColors, 'status');
    $('d-fprio').innerHTML = chips(B.priorities, B.priorityColors, 'priority');
    $('d-fassignee').innerHTML = SDL['assignee_all_option_value_none'] + (S.f.assignee === 'none' ? ' selected' : '') + SDL['unassigned_3'] + opts(B.agents, S.f.assignee);
    $('d-fcustomer').innerHTML = opts(B.customers, S.f.customer, SDL['customer_all']);
    $('d-fcategory').innerHTML = opts(B.categories, S.f.category, SDL['box_all']);
    $('d-ftags').value = S.f.tags; $('d-ftagmode').value = S.f.tag_mode;
    var n = S.f.status.length + S.f.priority.length + (S.f.assignee ? 1 : 0) + (S.f.customer ? 1 : 0) + (S.f.category ? 1 : 0) + (S.f.tags ? 1 : 0);
    $('d-ftoggle').innerHTML = '<i class="fa fa-sliders" aria-hidden="true"></i>' + (n ? ' <b>' + n + '</b>' : '');
    $('d-ftoggle').classList.toggle('has', n > 0); $('d-ftoggle').classList.toggle('icon', !n);
    $('d-ftoggle').setAttribute('aria-label', n ? SDL['filters_2'] + n + SDL['x_12'] : SDL['filters']);
}
$('d-ftoggle').onclick = function () { this.setAttribute('aria-expanded', $('d-filters').classList.toggle('on') ? 'true' : 'false'); };
$('d-filters').addEventListener('click', function (e) { var c = e.target.closest('.d-chip'); if (!c) { return; } var a = S.f[c.dataset.k], i = a.indexOf(c.dataset.v); if (i >= 0) { a.splice(i, 1); } else { a.push(c.dataset.v); } S.page = 1; var back = document.activeElement === c ? [c.dataset.k, c.dataset.v] : null; renderFilters(); if (back) { var el = $('d-filters').querySelector('.d-chip[data-k="' + back[0] + '"][data-v="' + back[1] + '"]'); if (el) { el.focus(); } } load(); });
['d-fassignee', 'd-fcustomer', 'd-fcategory', 'd-ftagmode'].forEach(function (id) { $(id).onchange = function () { S.f.assignee = $('d-fassignee').value; S.f.customer = $('d-fcustomer').value; S.f.category = $('d-fcategory').value; S.f.tag_mode = $('d-ftagmode').value; S.page = 1; renderFilters(); load(); }; });
var tagTimer; $('d-ftags').oninput = function () { clearTimeout(tagTimer); tagTimer = setTimeout(function () { S.f.tags = $('d-ftags').value.trim(); S.page = 1; load(); }, 400); };
$('d-fclear').onclick = function () { S.f.status = []; S.f.priority = []; S.f.assignee = S.f.customer = S.f.category = S.f.tags = ''; S.page = 1; renderFilters(); load(); };
var kwTimer; $('d-kw').oninput = function () { clearTimeout(kwTimer); kwTimer = setTimeout(function () { S.f.kw = $('d-kw').value.trim(); S.page = 1; load(); }, 300); };
$('d-sort').onchange = function () { S.f.sort = this.value; load(); };
$('d-reload').onclick = function () { load(); if (S.sel) { openTicket(S.sel, true); } };
$('d-prev').onclick = function () { if (S.page > 1) { S.page--; load(); } };
$('d-next').onclick = function () { if (S.page < S.pages) { S.page++; load(); } };

// ---- list ---------------------------------------------------------------
function load(silent) {
    var p = new URLSearchParams({ queue: S.queue, page: S.page, kw: S.f.kw, assignee: S.f.assignee, customer: S.f.customer, category: S.f.category, tags: S.f.tags, tag_mode: S.f.tag_mode, sort: S.f.sort });
    S.f.status.forEach(function (x) { p.append('status[]', x); }); S.f.priority.forEach(function (x) { p.append('priority[]', x); });
    if (S.group) { p.append('group', S.group); }
    if (!silent) { $('d-items').innerHTML = '<div style="padding:14px">' + '<div class="d-skel"></div><div class="d-skel" style="width:70%"></div><div class="d-skel" style="width:85%"></div>'.repeat(3) + '</div>'; }
    return api(B.url.list + '?' + p.toString()).then(function (d) {
        if (d.error) { toast(SDL['could_not_load_the_list'], true); return; }
        S.items = d.items; S.counts = d.counts; S.total = d.total; S.pages = d.pages; S.page = d.page;
        renderQueues(); renderList(); syncUrl();
    });
}
function slaChip(it) {
    if (it.sla === 'none' || !it.sla_left) { return it.sla === 'met' ? soft(SDL['sla_met'], B.slaColors.met, 'fa-check') : ''; }
    return soft(it.sla_kind + ' ' + it.sla_left, B.slaColors[it.sla] || '#888', it.sla === 'breached' ? 'fa-exclamation-triangle' : 'fa-clock-o', 'SLA: ' + (B.slaStates[it.sla] || ''));
}
function renderList() {
    var box = $('d-items');
    $('d-total').innerHTML = '<b>' + esc(B.queues[S.queue]) + '</b><small>' + S.total + SDL['x_11'];
    $('d-page').textContent = S.page + ' / ' + S.pages;
    $('d-prev').disabled = S.page <= 1; $('d-next').disabled = S.page >= S.pages;
    $('d-sort').value = S.f.sort;
    if (!S.items.length) { box.innerHTML = SDL['no_tickets'] + (S.f.kw || $('d-ftoggle').classList.contains('has') ? SDL['try_other_search_words_or'] : SDL['this_box_is_empty']) + '</div></div>'; return; }
    var keepFocus = document.activeElement && document.activeElement.classList.contains('d-item') ? document.activeElement.dataset.id : null;
    box.innerHTML = S.items.map(function (it) {
        var who = it.requester || (CHICON[it.channel] ? CHICON[it.channel][2] : '—');
        return '<div class="d-item' + (S.sel === it.id ? ' sel' : '') + (it.waiting ? ' unread' : '') + '" data-id="' + it.id + '" role="button" tabindex="0" aria-label="' + esc(it.no + ' ' + it.subject + SDL['x_10'] + (B.statuses[it.status] || it.status) + (it.waiting ? SDL['customer_replied'] : '')) + '">' +
            '<input type="checkbox" class="ck" data-ck="' + it.id + '"' + (S.checked[it.id] ? ' checked' : '') + ' aria-label="' + esc(it.no) + SDL['select'] +
            avFor(it.channel, it.requester || it.subject) +
            '<div class="d-im"><div class="d-r1"><span class="who">' + esc(who) + '</span>' + (it.customer ? '<span class="org">' + esc(it.customer) + '</span>' : '') + '<span class="t" title="' + esc(fmt(it.updated)) + '">' + rel(it.updated) + '</span></div>' +
            '<div class="d-subj">' + esc(it.subject) + '</div>' +
            '<div class="d-prev"><span class="k">' + esc(it.no) + ' · </span>' + (it.last_kind === 'reply' ? SDL['x_9'] : (it.last_kind === 'note' ? SDL['x_8'] : '')) + esc(it.preview) + '</div>' +
            '<div class="d-r4"><span class="chips">' + pill(B.statuses[it.status] || it.status, B.statusColors[it.status] || '#888') +
            (it.priority === 'urgent' || it.priority === 'high' ? prio(it.priority) : '') + slaChip(it) +
            (it.occurrences > 1 ? soft(it.occurrences + SDL['times_2'], '#e5484d', 'fa-repeat', SDL['same_alert'] + it.occurrences + SDL['times_2']) : '') +
            (it.internal ? soft(SDL['internal'], '#8b95a3', 'fa-eye-slash', SDL['not_shown_to_the_customer']) : '') +
            it.tags.slice(0, 3).map(function (t) { return '<span class="sd-tag">' + esc(t) + '</span>'; }).join('') +
            '</span><span class="who2" title="' + esc(it.assignee_name ? SDL['assignee_3'] + it.assignee_name : SDL['unassigned_2']) + '">' + (it.assignee_name ? av(it.assignee_name, 's') : SDL['x_7']) + '</span>' +
            '</div></div></div>';
    }).join('');
    if (keepFocus) { var kf = box.querySelector('.d-item[data-id="' + keepFocus + '"]'); if (kf) { kf.focus({ preventScroll: true }); } }
    box.classList.toggle('bulking', Object.keys(S.checked).length > 0);
}
$('d-items').addEventListener('click', function (e) {
    var ck = e.target.closest('[data-ck]');
    if (ck) { e.stopPropagation(); if (ck.checked) { S.checked[ck.dataset.ck] = true; } else { delete S.checked[ck.dataset.ck]; } renderBulk(); $('d-items').classList.toggle('bulking', Object.keys(S.checked).length > 0); return; }
    var it = e.target.closest('.d-item'); if (it) { openTicket(parseInt(it.dataset.id, 10)); }
});

// ---- bulk ---------------------------------------------------------------
function renderBulk() {
    var n = Object.keys(S.checked).length;
    $('d-bulk').classList.toggle('on', n > 0); $('d-bcount').textContent = n;
    var a = $('d-baction').value;
    $('d-bvalue').innerHTML = a === 'status' ? opts(B.statuses) : (a === 'priority' ? opts(B.priorities) : SDL['unassigned'] + opts(B.agents, B.me.id));
}
$('d-baction').onchange = renderBulk;
$('d-bcancel').onclick = function () { S.checked = {}; renderBulk(); renderList(); };
$('d-bapply').onclick = function () {
    api(B.url.bulk, { action: $('d-baction').value, value: $('d-bvalue').value, ids: Object.keys(S.checked) }).then(function (r) { toast(r.message || SDL['changed'], !r.ok); S.checked = {}; renderBulk(); load(true); if (S.sel) { openTicket(S.sel, true); } });
};

// ---- ticket -------------------------------------------------------------
var lockTimer = null, lastHold = 0;
function openTicket(id, keep) {
    if (!id) { return; }
    var changing = S.sel !== id;
    if (changing) { saveDraft(); }
    S.sel = id; app.classList.add('opened');
    document.querySelectorAll('.d-item').forEach(function (el) { el.classList.toggle('sel', parseInt(el.dataset.id, 10) === id); });
    if (!keep) { $('d-detail').innerHTML = '<div style="padding:24px"><div class="d-skel" style="width:30%"></div><div class="d-skel" style="height:22px;width:60%"></div><div class="d-skel"></div><div class="d-skel" style="width:80%"></div></div>'; }
    api(u('ticket', id)).then(function (t) {
        if (t.error) { $('d-detail').innerHTML = SDL['ticket_not_found']; return; }
        if (S.sel !== id) { return; }
        var draft = keep && S.ticket && S.ticket.id === id ? { body: $('d-body') ? $('d-body').value : '', kind: S.kind } : null;
        S.ticket = t; renderTicket(draft); syncUrl();
    });
}
function syncUrl() {
    var url = B.url.base.replace(/\/$/, '') + (S.sel ? '/ticket/' + S.sel : '') + '?queue=' + encodeURIComponent(S.queue);
    try { history.replaceState(history.state, '', url); } catch (e) {}
}
function msgHtml(m) {
    if (m.kind === 'system') { return '<div class="d-sys"><span>' + esc(m.body) + ' · ' + esc(fmt(m.at)) + (m.mail === 'failed' ? SDL['the_mail_could_not_be'] : '') + '</span></div>'; }
    var name = m.author || (m.kind === 'customer' ? SDL['customers'] : SDL['assignee_2']);
    return '<div class="d-msg ' + m.kind + '">' + av(name) + '<div class="d-bubble"><div class="d-mh"><b>' + esc(name) + '</b><span class="kind">' + (KICON[m.kind] ? '<i class="fa ' + KICON[m.kind] + '" aria-hidden="true"></i>' : '') + esc(KIND[m.kind] || m.kind) + '</span>' +
        (m.kind === 'customer' && m.via ? '<span>' + esc(B.channels[m.via] || m.via) + '</span>' : '') +
        (m.mail === 'sent' ? SDL['sent_2'] : '') + (m.mail === 'failed' ? SDL['not_sent'] : '') +
        (m.minutes ? '<span><i class="fa fa-clock-o" aria-hidden="true"></i> ' + m.minutes + SDL['min_3'] : '') +
        '<span class="t" title="' + esc(fmt(m.at)) + '">' + rel(m.at) + '</span></div><div class="d-mb">' + esc(m.body) + '</div>' + (m.files ? '<div class="d-mf"><i class="fa fa-paperclip" aria-hidden="true"></i> ' + esc(m.files) + '</div>' : '') + '</div></div>';
}
function slaBlock(t) {
    var s = t.sla, rows = '';
    var line = function (label, due, done, left) {
        if (!due) { return ''; }
        var state = done ? (new Date(String(done).replace(' ', 'T')) > new Date(String(due).replace(' ', 'T')) ? 'breached' : 'met') : (left.indexOf(SDL['over']) >= 0 ? 'breached' : (t.sla.state === 'warning' ? 'warning' : 'ok'));
        var color = B.slaColors[state];
        var ic = state === 'breached' ? 'fa-exclamation-triangle' : (done ? 'fa-check' : 'fa-clock-o');
        return '<div class="d-slab"><span>' + label + '</span><b class="sd-tone" style="--c:' + color + '"><i class="fa ' + ic + '" aria-hidden="true"></i> ' + (done ? (state === 'met' ? SDL['on_time'] : SDL['closed_late']) : esc(left)) + SDL['due_2'] + esc(fmt(due)) + '</div>';
    };
    rows += line(SDL['first_reply'], s.first_due, s.first_done, s.first_left || '');
    rows += line(SDL['resolved_2'], s.resolve_due, s.resolve_done, s.resolve_left || '');
    if (!rows) { return SDL['no_sla_the_customer_has']; }
    return rows + (s.paused ? SDL['the_clock_is_stopped_while'] : '');
}
function renderTicket(draft) {
    var t = S.ticket, st = t.status;
    var tpl = SDL['templates'] + B.templates.filter(function (x) { return !x.category || x.category === String(t.category || ''); }).map(function (x) { return '<option value="' + x.id + '">' + esc(x.name) + '</option>'; }).join('');
    var h = SDL['x_6'] + esc(t.no) + '</span><span class="m">' + esc(B.channels[t.channel] || '') + SDL['received'] + esc(fmt(t.created)) + '</span>' +
        '<span class="acts"><a class="sd-btn small ghost icon" href="' + esc(u('edit', t.id)) + SDL['title_edit_all_fields_on'] + (S.side ? 'true' : 'false') + '"><i class="fa fa-columns" aria-hidden="true"></i></button></span></div>' +
        '<h2 class="d-title">' + esc(t.subject) + '</h2><div class="d-chips2">' + pill(B.statuses[st] || st, B.statusColors[st] || '#888') + prio(t.priority, true) +
        (t.sla.state !== 'none' ? soft('SLA ' + (B.slaStates[t.sla.state] || ''), B.slaColors[t.sla.state] || '#888', t.sla.state === 'breached' ? 'fa-exclamation-triangle' : (t.sla.state === 'met' ? 'fa-check' : 'fa-clock-o')) : '') +
        (!t.customer_visible ? soft(SDL['not_shown_to_the_customer'], '#8b95a3', 'fa-eye-slash') : '') + (t.require_otp ? soft(SDL['verification_code_on'], '#8e4ec6', 'fa-shield') : '') +
        (t.occurrences > 1 ? soft(t.occurrences + SDL['times'], '#e5484d', 'fa-repeat') : '') + (t.csat ? soft(SDL['satisfaction'] + t.csat + ' / 5', '#f08c2b', 'fa-star') : '') +
        (t.stage ? soft(t.stage, '#3b82f6', 'fa-flag-o', SDL['stage_2']) : '') +
        (t.requester_name || t.requester_email ? '<span class="from"><i class="fa fa-user-o" aria-hidden="true"></i><span>' + (t.requester_name ? '<b>' + esc(t.requester_name) + '</b> ' : '') + (t.requester_email ? (t.requester_name ? '&lt;' + esc(t.requester_email) + '&gt;' : esc(t.requester_email)) : '') + '</span></span>' : '') + '</div></div>';

    h += '<div class="d-body' + (S.side ? '' : ' noside') + '" id="d-bodybox"><div class="d-main">';
    if (t.other_editor) { h += '<div class="d-banner red" id="d-lockbar" role="alert"><i class="fa fa-user" aria-hidden="true"></i> ' + esc(t.other_editor) + SDL['is_writing_a_reply_make_2']; } else { h += '<div class="d-banner red" id="d-lockbar" role="alert" style="display:none"></div>'; }
    if (t.has_password) { h += SDL['this_looks_like_a_password']; }
    h += '<div class="d-thread" id="d-thread"><div class="d-msg customer">' + avFor(t.channel, t.requester_name || t.requester_email || SDL['customers']) + '<div class="d-bubble"><div class="d-mh"><b>' + esc(t.requester_name || t.requester_email || (CHICON[t.channel] ? CHICON[t.channel][2] : SDL['customers'])) + SDL['content_span_class_t_title'] + esc(fmt(t.created)) + '">' + rel(t.created) + '</span></div><div class="d-mb">' + esc(t.description) + '</div>' + (t.description_files ? '<div class="d-mf"><i class="fa fa-paperclip" aria-hidden="true"></i> ' + esc(t.description_files) + '</div>' : '') + '</div></div>';
    h += t.messages.map(msgHtml).join('') + '</div>';

    h += SDL['reply_to_customer_internal_note'] +
        SDL['x_5'] + tpl + '</select></div>' +
        '<div class="d-to" id="d-to">' + (t.requester_email ? SDL['to'] + esc(t.requester_email) + '</b><label for="d-cc">CC</label><input type="text" id="d-cc" value="' + (t.masked.cc ? masked(t.masked.cc) + '>' : esc(t.cc) + SDL['placeholder_none']) : SDL['the_customer_has_no_mail_2']) + '</div>' +
        SDL['x_4'] +
        SDL['x_3'] +
        SDL['ctrl_enter_to_send'] +
        SDL['keep_the_status'] + opts(B.statuses) + SDL['send_2'];
    h += '</div>';

    // side
    var agents = SDL['none_2'] + opts(B.agents, t.assignee);
    var assets = Object.keys(t.assets || {}).length ? SDL['it_assets_none'] + opts(t.assets, t.asset) + '</select></div>' : '';
    h += SDL['x_2'] +
        SDL['tickets'] +
        ((t.stages || []).length ? SDL['stage'] + t.stages.map(function (s) { return '<option value="' + esc(s) + '"' + (s === t.stage ? ' selected' : '') + '>' + esc(s) + '</option>'; }).join('') + '</select>' +
            SDL['span_style_width'] + Math.max(0, Math.min(100, t.progress | 0)) + '%"></span></span><small>' + (t.progress | 0) + '%</small></div></div>' : '') +
        SDL['status'] + opts(B.statuses, st) + '</select></div>' +
        SDL['priority'] + opts(B.priorities, t.priority) + '</select></div>' +
        SDL['assignee'] + agents + '</select></div>' +
        SDL['category'] + opts(B.categories, t.category, SDL['none']) + '</select></div>' +
        SDL['customers_3'] + opts(B.customers, t.customer, SDL['none']) + '</select></div>' + assets +
        SDL['tags_input_type_text_id'] + (t.masked.tags ? masked(t.masked.tags) + '></div>' : esc(t.tags) + SDL['placeholder_comma_separated']) +
        SDL['show_to_the_customer_input'] + (t.customer_visible ? ' checked' : '') + '><span></span></span></label>' +
        SDL['verification_code_to_open_input'] + (t.require_otp ? ' checked' : '') + '><span></span></span></label>' +
        SDL['total_work_time'] + t.time_spent + SDL['min_2'];
    h += '<div class="d-sec"><h4><i class="fa fa-clock-o" aria-hidden="true"></i>SLA</h4>' + slaBlock(t) + '</div>';
    if (t.call_on) {
        h += SDL['call'] + (t.requester_email
            ? SDL['send_a_call_link_mails']
            : SDL['the_customer_has_no_mail']) + '</div>';
    }
    if (t.quotes_on && t.box_kind === 'quote') {
        h += SDL['quote'] + (t.quote
            ? (t.quote.url ? '<a href="' + esc(t.quote.url) + '" target="_blank" rel="noopener"><b>' + esc(t.quote.title) + '</b></a>' : '<b>' + esc(t.quote.title) + '</b>') + (t.quote.total ? ' <span class="sd-sub">' + esc(t.quote.total) + '</span>' : '')
            : !t.quote_can ? SDL['no_quote_yet_you_may']
            : SDL['make_a_quote_makes_and']) + '</div>';
    }
    if (t.sales_on && t.box_kind === 'trial') {
        h += SDL['trial_key'] +
            SDL['key_input_type_text_id'] + (t.masked.trial_key ? masked(t.masked.trial_key) : esc(t.trial_key) + '"') + ' autocomplete="off"></div>' +
            SDL['due_input_type_date_id'] + esc(t.trial_until) + '"></div>' +
            SDL['used_for_and_in_replies'];
    }
    if (t.ai_on) {
        h += '<div class="d-sec" id="d-ai"><h4><i class="fa fa-android" aria-hidden="true"></i>' + esc(SDL['ai_reply']) + '</h4>' +
            (t.ai_state ? '<div class="sd-sub">' + esc(t.ai_state.text) + '</div>' : '') +
            (t.ai_draft ? '<div style="white-space:pre-wrap;max-height:160px;overflow:auto;margin:6px 0">' + esc(t.ai_draft) + '</div><button type="button" class="sd-btn small" id="d-ai-use"><i class="fa fa-level-down" aria-hidden="true"></i>' + esc(SDL['ai_use_draft']) + '</button>' : '') +
            (t.ai_memo ? '<div class="sd-sub" style="white-space:pre-wrap;margin-top:6px"><b>' + esc(SDL['ai_memo']) + '</b><br>' + esc(t.ai_memo) + '</div>' : '') +
            (t.ai_can ? '<div style="margin-top:6px"><button type="button" class="sd-btn small" id="d-ai-ask"><i class="fa fa-magic" aria-hidden="true"></i>' + esc(SDL['ai_ask']) + '</button></div>' : '') +
            '</div>';
    }
    if (t.pm_on) {
        h += '<div class="d-sec"><h4><i class="fa fa-tasks" aria-hidden="true"></i>ExmentPM</h4>' + (t.pm
            ? (t.pm.url ? '<a href="' + esc(t.pm.url) + '" target="_blank" rel="noopener"><b>' + esc(t.pm.subject) + '</b></a>' : '<b>' + esc(t.pm.subject) + '</b>') + (t.pm.status ? ' ' + soft(t.pm.status, '#3b82f6', 'fa-flag-o', SDL['issue_status']) : '')
            : !t.pm_can ? SDL['no_issue_yet_you_may']
            : SDL['choose_a_project_make_an']) + '</div>';
    }
    if (t.customer_info) {
        var c = t.customer_info, pct = c.contract_hours ? Math.min(100, Math.round(c.month_minutes * 100 / (parseFloat(c.contract_hours) * 60))) : null;
        h += SDL['customers_2'] + av(c.name, 'l') + '<div><a href="' + esc(u('customer', c.id)) + '"><b>' + esc(c.name) + '</b></a>' + (c.phone ? '<div class="sd-sub"><i class="fa fa-phone" aria-hidden="true"></i> ' + esc(c.phone) + '</div>' : '') + '</div></div>' +
            SDL['work_this_month'] + Math.floor(c.month_minutes / 60) + SDL['h_2'] + (c.month_minutes % 60) + SDL['min'] + (c.contract_hours ? ' / ' + esc(c.contract_hours) + SDL['h'] : '') + '</b></div>' +
            (pct != null ? SDL['div_class_sd_bar_role'] + pct + '%"><span class="' + (pct >= 100 ? 'over' : (pct >= 80 ? 'warn' : '')) + '" style="width:' + pct + '%"></span></div>' + (pct >= 100 ? SDL['over_the_contract_hours'] : '') : '') +
            (c.note ? '<div class="sd-sub" style="margin-top:8px;white-space:pre-wrap">' + esc(c.note) + '</div>' : '') + '</div>';
    }
    if (t.asset_info) { var a = t.asset_info; h += SDL['it_assets_a_href'] + esc(u('asset', a.id)) + '"><b>' + esc(a.name) + '</b></a><div class="sd-sub">' + esc([a.kind, a.model, a.os].filter(Boolean).join(' · ')) + '</div>' + (a.warranty_end ? SDL['maintenance_warranty'] + esc(a.warranty_end) + '</div>' : '') + (a.expires_on ? SDL['due'] + esc(a.expires_on) + '</div>' : '') + '</div>'; }
    h += SDL['customer_link'] + (t.customer_visible ? SDL['copy_link'] + (t.links ? SDL['revoke'] : '') + SDL['shows_only_this_ticket_without'] +
        (t.access.length ? SDL['access_log'] + t.access.map(function (x) { return '<div>' + esc(rel(x.at)) + ' · ' + esc(x.action) + ' · ' + esc(x.ip || '') + '</div>'; }).join('') + '</div>' : '') : SDL['set_not_to_show_to']) + '</div>';
    h += SDL['knowledge'] + knHtml(t.suggest) + SDL['make_knowledge_from_this_ticket'];
    if (t.files.length) { h += SDL['files'] + t.files.map(function (f) { return '<a href="' + esc(f.url) + '" target="_blank" rel="noopener"><i class="fa fa-file-o" aria-hidden="true"></i>' + esc(f.name) + '</a>'; }).join('') + '</div>'; }
    if (t.related.length) { h += SDL['tickets_of_the_same_customer'] + t.related.map(function (r) { return '<a href="#" data-open="' + r.id + '">' + pill(B.statuses[r.status] || r.status, B.statusColors[r.status] || '#888') + '<span class="s">' + esc(r.subject) + '</span></a>'; }).join('') + '</div>'; }
    if (t.problems_on) {
        h += SDL['problems'] + (t.problem
            ? '<a href="' + esc(u('problem', t.problem.id)) + '"><b>' + esc(t.problem.no) + '</b> ' + esc(t.problem.title) + SDL['unlink']
            : SDL['link_make_a_problem_from']) + '</div>';
    }
    h += SDL['merge_merge_merges_this_ticket'];
    h += '</aside></div>';

    $('d-detail').innerHTML = h;
    var th = $('d-thread'); th.scrollTop = th.scrollHeight;
    setKind(draft ? draft.kind : 'reply');
    var saved = draft ? draft.body : loadDraft(t.id); if (saved) { $('d-body').value = saved; }
    // the draft of the AI (BYO AI) in an empty reply: the person checks it and sends it
    else if (t.ai_on && t.ai_draft && !draft) { $('d-body').value = t.ai_draft; }
    bindTicket();
}
function knHtml(list) { if (!list || !list.length) { return SDL['nothing_found']; } return list.map(function (k) { return '<a href="#" data-k="' + k.id + '">' + esc(k.title) + (k.public ? SDL['public'] : '') + '<small>' + esc(k.snippet) + '</small></a>'; }).join(''); }
function setKind(kind) {
    S.kind = kind; var c = $('d-comp'); if (!c) { return; }
    c.classList.toggle('note', kind === 'note');
    c.querySelectorAll('.d-ctab').forEach(function (x) { x.classList.toggle('on', x.dataset.kind === kind); x.setAttribute('aria-pressed', x.dataset.kind === kind ? 'true' : 'false'); });
    $('d-to').style.display = kind === 'note' ? 'none' : '';
    $('d-send').querySelector('span').textContent = kind === 'note' ? SDL['add_note'] : SDL['send'];
    $('d-body').placeholder = kind === 'note' ? SDL['internal_note_not_shown_to'] : SDL['write_a_reply_do_not'];
}
function insert(text) { var b = $('d-body'); b.value = b.value ? b.value.replace(/\s*$/, '') + '\n\n' + text : text; b.focus(); hold(); }
function hold() { var now = Date.now(); if (!S.sel || now - lastHold < 50000) { return; } lastHold = now; api(u('lock', S.sel), {}).then(function (d) { var bar = $('d-lockbar'); if (!bar) { return; } if (d && d.mine === false && d.user_name) { bar.style.display = ''; bar.innerHTML = '<i class="fa fa-user"></i> ' + esc(d.user_name) + SDL['is_writing_a_reply_make']; } else { bar.style.display = 'none'; } }); }
function draftKey(id) { return 'sd_draft_' + id; }
function saveDraft() { try { var b = $('d-body'); if (b && S.ticket) { if (b.value.trim()) { localStorage.setItem(draftKey(S.ticket.id), b.value); } else { localStorage.removeItem(draftKey(S.ticket.id)); } } } catch (e) {} }
function loadDraft(id) { try { return localStorage.getItem(draftKey(id)) || ''; } catch (e) { return ''; } }
function update(data, msg) { return api(u('update', S.sel), data).then(function (r) { if (r.ok === false) { toast(r.message || SDL['could_not_save'], true); } else { toast(msg || SDL['saved']); } load(true); openTicket(S.sel, true); }); }

// ---- a call with the customer by a link: the agent's side --------------------------
var CALL = null;
function callSend(type, payload) {
    if (!CALL) { return Promise.resolve(); }
    // one JSON text, past the server's trimming of input strings (an SDP ends with CRLF)
    return api(u('call_signal', CALL.id), { type: type, payload_json: payload == null ? '' : JSON.stringify(payload) });
}
// once in this browser for a set of servers: the call uses a server outside this site
// (the setting of the call's STUN / TURN names one); the text and the manual come from the server
function callOutsideNote(box, o, before, light) {
    if (!box || !o || !o.hosts || !o.hosts.length) { return; }
    var key = 'exment-call-outside:' + o.hosts.join(',');
    try {
        if (window.localStorage.getItem(key)) { return; }
        window.localStorage.setItem(key, '1');
    } catch (e) { /* no storage (a private window): said on each call */ }
    var n = document.createElement('div');
    n.className = 'call-outside';
    n.setAttribute('role', 'note');
    n.style.cssText = 'display:flex;gap:8px;align-items:flex-start;padding:8px 10px;font-size:12px;line-height:1.5;border-radius:8px;margin:4px;' +
        (light ? 'background:#fff7e6;color:#5c3d00;border:1px solid #f0d199' : 'background:#2b2b2b;color:#eee');
    var tx = document.createElement('span');
    tx.style.flex = '1';
    tx.textContent = o.text + ' ';
    if (o.manual) {
        var a = document.createElement('a');
        a.href = o.manual;
        a.target = '_blank';
        a.rel = 'noopener';
        a.style.color = light ? 'inherit' : '#9cc3ff';
        a.style.textDecoration = 'underline';
        a.textContent = o.more;
        tx.appendChild(a);
    }
    var x = document.createElement('button');
    x.type = 'button';
    x.textContent = '\u00d7';
    x.title = o.close;
    x.setAttribute('aria-label', o.close);
    x.style.cssText = 'border:0;background:none;color:inherit;cursor:pointer;font-size:16px;line-height:1;padding:0 4px;min-width:auto';
    x.onclick = function () { if (n.parentNode) { n.parentNode.removeChild(n); } };
    n.appendChild(tx);
    n.appendChild(x);
    box.insertBefore(n, before || box.firstChild);
}
function callOpen(id, ice, t, outside) {
    var w = document.createElement('div');
    w.className = 'd-call';
    w.style.cssText = 'position:fixed;right:16px;bottom:16px;width:min(520px,calc(100% - 32px));background:#111;color:#fff;border-radius:12px;z-index:1090;box-shadow:0 10px 30px rgba(0,0,0,.35);overflow:hidden';
    w.innerHTML = '<video autoplay playsinline style="width:100%;max-height:50vh;background:#000;display:none"></video><audio autoplay></audio>' +
        '<div style="padding:8px 10px"><div class="st" style="font-size:12px;color:#ccc;margin-bottom:6px"></div>' +
        SDL['x'] +
        SDL['mic_screen_hang_up'];
    document.body.appendChild(w);
    callOutsideNote(w, outside, null, false);
    var pc = new RTCPeerConnection({ iceServers: ice });
    CALL = { id: id, pc: pc, box: w, after: 0, mic: null, screen: null, timer: null, making: false, ready: false, ticket: t.id };
    var stx = function (s) { if (CALL) { w.querySelector('.st').textContent = s; } };
    stx(SDL['waiting_for_the_customer_to']);
    pc.onicecandidate = function (e) { if (e.candidate) { callSend('ice', e.candidate.toJSON()); } };
    pc.ontrack = function (e) {
        var v = w.querySelector('video');
        if (e.track.kind === 'video') {
            v.srcObject = new MediaStream([e.track]); v.style.display = 'block';
            e.track.onended = e.track.onmute = function () { v.style.display = 'none'; };
            e.track.onunmute = function () { v.style.display = 'block'; };
        } else { w.querySelector('audio').srcObject = e.streams[0] || new MediaStream([e.track]); }
    };
    pc.onconnectionstatechange = function () {
        var s = pc.connectionState;
        stx(s === 'connected' ? SDL['in_a_call'] : s === 'failed' ? SDL['could_not_connect_a_relay'] : s === 'disconnected' ? SDL['the_connection_is_unstable'] : SDL['connecting']);
    };
    pc.onnegotiationneeded = function () {
        if (!CALL || !CALL.ready) { return; }
        CALL.making = true;
        pc.setLocalDescription().then(function () { return callSend('offer', pc.localDescription.toJSON()); }).finally(function () { if (CALL) { CALL.making = false; } });
    };
    w.querySelector('.end').onclick = function () { callClose(true); };
    w.querySelector('.mu').onclick = function () { if (!CALL || !CALL.mic) { return; } var tr = CALL.mic.getAudioTracks()[0]; tr.enabled = !tr.enabled; this.textContent = tr.enabled ? SDL['mic'] : SDL['mic_off']; };
    w.querySelector('.sh').onclick = function () {
        var btn = this;
        if (!CALL) { return; }
        if (CALL.screen) { CALL.screen.stream.getTracks().forEach(function (x) { x.stop(); }); try { pc.removeTrack(CALL.screen.sender); } catch (e) { /* gone */ } CALL.screen = null; btn.textContent = SDL['screen']; return; }
        navigator.mediaDevices.getDisplayMedia({ video: true }).then(function (stream) {
            var track = stream.getVideoTracks()[0];
            CALL.screen = { stream: stream, sender: pc.addTrack(track, stream) };
            btn.textContent = SDL['screen_stop'];
            track.onended = function () { if (CALL && CALL.screen) { btn.click(); } };
        }).catch(function () { /* said no */ });
    };
    navigator.mediaDevices.getUserMedia({ audio: true }).then(function (stream) {
        CALL.mic = stream;
        stream.getTracks().forEach(function (x) { pc.addTrack(x, stream); });
        callPoll();
    }).catch(function () { toast(SDL['could_not_use_the_microphone'], true); callClose(true); });
}
function callPoll() {
    if (!CALL) { return; }
    var id = CALL.id;
    api(u('call_signals', id) + '?after=' + CALL.after).then(function (d) {
        if (!CALL || CALL.id !== id) { return; }
        var chain = Promise.resolve();
        (d.signals || []).forEach(function (s) { CALL.after = Math.max(CALL.after, s.id); chain = chain.then(function () { return callOn(s); }).catch(function () { /* one bad signal */ }); });
        chain.then(function () { if (d.ended) { callClose(false); return; } if (CALL) { CALL.timer = setTimeout(callPoll, 1000); } });
    }).catch(function () { if (CALL) { CALL.timer = setTimeout(callPoll, 2000); } });
}
function callOn(s) {
    var pc = CALL.pc;
    if (s.type === 'hangup') { toast(SDL['the_customer_ended_the_call']); callClose(true); return; }
    if (s.type === 'join') {
        // the agent makes the first offer (the customer is the polite side)
        CALL.ready = true;
        return pc.setLocalDescription().then(function () { return callSend('offer', pc.localDescription.toJSON()); });
    }
    if (s.type === 'offer' || s.type === 'answer') {
        if (s.type === 'offer' && (CALL.making || pc.signalingState !== 'stable')) { return; }
        var desc = s.payload || {};
        if (desc.sdp && !/\r\n$/.test(desc.sdp)) { desc = { type: desc.type, sdp: desc.sdp + '\r\n' }; }
        return pc.setRemoteDescription(desc).then(function () {
            CALL.ready = true;
            if (s.type === 'offer') { return pc.setLocalDescription().then(function () { return callSend('answer', pc.localDescription.toJSON()); }); }
        });
    }
    if (s.type === 'ice' && s.payload) { return pc.addIceCandidate(s.payload).catch(function () { /* late */ }); }
}
function callClose(tell) {
    if (!CALL) { return; }
    var c = CALL;
    CALL = null;
    clearTimeout(c.timer);
    var notes = c.box.querySelector('.nt').value;
    if (tell) { api(u('call_end', c.id), { notes: notes }).then(function () { if (S.sel === c.ticket) { openTicket(c.ticket, true); } }); }
    [c.mic, c.screen && c.screen.stream].forEach(function (st) { if (st) { st.getTracks().forEach(function (x) { x.stop(); }); } });
    try { c.pc.close(); } catch (e) { /* closed */ }
    if (c.box.parentNode) { c.box.parentNode.removeChild(c.box); }
}
window.addEventListener('beforeunload', function () { if (CALL) { callClose(true); } });

function bindTicket() {
    var t = S.ticket;
    var cl = $('d-call-link');
    if (cl) {
        cl.onclick = function () {
            if (CALL) { toast(SDL['already_in_a_call'], true); return; }
            cl.disabled = true;
            api(u('call_link', t.id), {}).then(function (r) {
                cl.disabled = false;
                if (!r || r.ok === false) { toast((r && r.message) || SDL['could_not_do_it'], true); return; }
                toast(r.mailed ? SDL['the_call_link_was_sent'] : SDL['the_link_was_made_but'], !r.mailed);
                callOpen(r.call, r.ice || [], t, r.ice_outside);
            });
        };
    }
    var aiUse = $('d-ai-use');
    if (aiUse) { aiUse.onclick = function () { setKind('reply'); $('d-body').value = t.ai_draft; $('d-body').focus(); hold(); }; }
    var aiAsk = $('d-ai-ask');
    if (aiAsk) {
        aiAsk.onclick = function () {
            aiAsk.disabled = true;
            api(u('ai_reply', t.id), new FormData()).then(function (r) { toast(r.message || (r.ok === false ? SDL['could_not_do_it'] : SDL['ai_asked']), r.ok === false); openTicket(t.id, true); });
        };
    }
    var qm = $('d-quote-make');
    if (qm) {
        qm.onclick = function () {
            qm.disabled = true;
            api(u('quote', t.id), new FormData()).then(function (r) { toast(r.message || (r.ok === false ? SDL['could_not_do_it'] : SDL['quote_made']), r.ok === false); if (r.ok !== false && r.redirect) { window.open(r.redirect, '_blank'); } openTicket(t.id, true); });
        };
    }
    var pmSel = $('d-pm-project');
    if (pmSel) {
        api(B.url.pm_projects).then(function (d) {
            Object.keys(d.projects || {}).forEach(function (k) { var o = document.createElement('option'); o.value = k; o.textContent = d.projects[k]; pmSel.appendChild(o); });
        });
        pmSel.onchange = function () { $('d-pm-make').disabled = !pmSel.value; };
        $('d-pm-make').onclick = function () {
            var b = this; b.disabled = true;
            var fd = new FormData(); fd.append('project', pmSel.value);
            api(u('pm_issue', t.id), fd).then(function (r) { toast(r.message || (r.ok === false ? SDL['could_not_do_it'] : SDL['issue_made']), r.ok === false); openTicket(t.id, true); });
        };
    }
    $('d-comp').querySelectorAll('.d-ctab').forEach(function (x) { x.onclick = function () { setKind(x.dataset.kind); $('d-body').focus(); }; });
    $('d-body').addEventListener('input', function () { hold(); this.style.height = 'auto'; this.style.height = Math.min(320, Math.max(92, this.scrollHeight)) + 'px'; });
    $('d-tpl').onchange = function () { var id = parseInt(this.value, 10), x = B.templates.filter(function (y) { return y.id === id; })[0]; this.value = ''; if (!x) { return; }
        var text = x.body.split('{name}').join(t.requester_name || SDL['customers']).split('{ticket_no}').join(t.no).split('{subject}').join(t.subject).split('{link}').join(SDL['added_to_reply_mails_automatically']).split('{trial_key}').join(t.trial_key || '').split('{trial_until}').join(t.trial_until || '');
        insert(text); if (x.status) { $('d-after').value = x.status; } };
    $('d-files').onchange = function () { $('d-fcount').textContent = this.files.length ? ' ' + this.files.length : ''; };
    $('d-send').onclick = send;
    $('d-sidebtn').onclick = toggleSide;
    var back = $('d-back'); if (back) { back.onclick = function () { app.classList.remove('opened'); }; }
    $('d-detail').querySelectorAll('[data-p]').forEach(function (el) {
        el.addEventListener('change', function () { var d = {}; d[el.dataset.p] = el.type === 'checkbox' ? (el.checked ? '1' : '0') : el.value; update(d); });
    });
    $('d-detail').querySelectorAll('[data-open]').forEach(function (a) { a.onclick = function (e) { e.preventDefault(); openTicket(parseInt(a.dataset.open, 10)); }; });
    var kl = $('d-klist');
    var bindK = function () { kl.querySelectorAll('[data-k]').forEach(function (a) { a.onclick = function (e) { e.preventDefault(); api(B.url.ksearch + '?q=' + encodeURIComponent(a.firstChild.textContent)).then(function (d) { var k = (d.items || []).filter(function (x) { return String(x.id) === a.dataset.k; })[0]; if (k) { insert(k.url ? k.title + '\n' + k.url : k.body); } }); }; }); };
    bindK();
    var kt; $('d-ks').oninput = function () { var q = this.value; clearTimeout(kt); kt = setTimeout(function () { if (!q.trim()) { kl.innerHTML = knHtml(t.suggest); bindK(); return; } api(B.url.ksearch + '?q=' + encodeURIComponent(q)).then(function (d) { kl.innerHTML = knHtml(d.items); bindK(); }); }, 300); };
    $('d-tok').onclick = function () { api(u('knowledge', t.id), {}).then(function (r) { if (r.redirect) { toast(r.message); window.open(r.redirect, '_blank'); } else { toast(r.message || SDL['could_not_do_it'], true); } }); };
    var lk = $('d-link'); if (lk) { lk.onclick = function () { api(u('share', t.id), { action: 'link' }).then(function (r) { if (!r.link) { toast(r.message || SDL['could_not_do_it'], true); return; } var done = function () { toast(SDL['link_copied']); }; if (navigator.clipboard) { navigator.clipboard.writeText(r.link).then(done, function () { window.prompt(SDL['link'], r.link); }); } else { window.prompt(SDL['link'], r.link); } openTicket(t.id, true); }); }; }
    var rv = $('d-revoke'); if (rv) { rv.onclick = function () { if (!confirm(SDL['all_links_of_this_ticket'])) { return; } api(u('share', t.id), { action: 'revoke' }).then(function (r) { toast(r.message); openTicket(t.id, true); }); }; }
    var pl = $('d-plink'); if (pl) { pl.onclick = function () { var no = $('d-pno').value.trim(); if (!no) { return; } api(u('problem_link', t.id), { action: 'link', no: no }).then(function (r) { toast(r.message, r.ok === false); openTicket(t.id, true); }); }; }
    var pn = $('d-pnew'); if (pn) { pn.onclick = function () { if (!confirm(SDL['makes_a_new_problem_from'])) { return; } api(u('problem_link', t.id), { action: 'new' }).then(function (r) { toast(r.message, r.ok === false); if (r.redirect && r.ok !== false) { window.location.href = r.redirect; } }); }; }
    var pu = $('d-punlink'); if (pu) { pu.onclick = function () { api(u('problem_link', t.id), { action: 'unlink' }).then(function (r) { toast(r.message, r.ok === false); openTicket(t.id, true); }); }; }
    $('d-merge').onclick = function () { var into = $('d-into').value.trim(); if (!into || !confirm(SDL['merge_this_ticket_into'] + into + SDL['and_close_this_ticket'])) { return; } api(u('merge', t.id), { into: into }).then(function (r) { toast(r.message, r.ok === false); var m = /ticket\/(\d+)/.exec(r.redirect || ''); load(true); if (m && r.ok !== false) { openTicket(parseInt(m[1], 10)); } }); };
}
function send() {
    var body = $('d-body').value.trim(), files = $('d-files').files;
    if (!body && !files.length) { toast(SDL['please_write_the_body'], true); $('d-body').focus(); return; }
    var fd = new FormData(); fd.append('body', body); fd.append('kind', S.kind); fd.append('status', $('d-after').value); fd.append('time_spent', $('d-min').value || '0');
    if ($('d-cc')) { fd.append('cc', $('d-cc').value); }
    for (var i = 0; i < files.length; i++) { fd.append('files[]', files[i]); }
    var btn = $('d-send'); btn.disabled = true; btn.querySelector('span').textContent = SDL['sending'];
    api(u('reply', S.sel), fd).then(function (r) {
        btn.disabled = false;
        toast(r.message || (r.ok ? SDL['sent'] : SDL['could_not_send']), r.ok === false);
        $('d-body').value = ''; try { localStorage.removeItem(draftKey(S.sel)); } catch (e) {}
        load(true); openTicket(S.sel, true);
    }).catch(function () { btn.disabled = false; setKind(S.kind); toast(SDL['could_not_send_check_your'], true); });
}
function toggleSide() { S.side = !S.side; try { localStorage.setItem('sd_side', S.side ? '1' : '0'); } catch (e) {} var b = $('d-bodybox'); if (b) { b.classList.toggle('noside', !S.side); } var sb = $('d-sidebtn'); if (sb) { sb.setAttribute('aria-pressed', S.side ? 'true' : 'false'); } }
$('d-help').addEventListener('click', function (e) { if (e.target === this) { this.classList.remove('on'); } });

// ---- keyboard -----------------------------------------------------------
document.addEventListener('keydown', function (e) {
    if (!document.body.contains(root)) { return; }
    var tag = (e.target.tagName || '').toLowerCase(), typing = tag === 'input' || tag === 'textarea' || tag === 'select';
    if ((e.ctrlKey || e.metaKey) && e.key === 'Enter' && e.target.id === 'd-body') { e.preventDefault(); send(); return; }
    if (e.key === 'Escape') { $('d-help').classList.remove('on'); if (typing) { e.target.blur(); } return; }
    if (typing || e.ctrlKey || e.metaKey || e.altKey) { return; }
    // Queues, tickets, filter chips and the reply/note tabs work like buttons from the keyboard.
    if ((e.key === 'Enter' || e.key === ' ') && e.target.matches && e.target.matches('.d-q,.d-item,.d-chip,.d-ctab')) { e.preventDefault(); e.target.click(); return; }
    var idx = S.items.findIndex(function (x) { return x.id === S.sel; });
    switch (e.key) {
        case 'j': case 'ArrowDown': if (S.items[idx + 1]) { e.preventDefault(); openTicket(S.items[idx + 1].id); scrollSel(); } break;
        case 'k': case 'ArrowUp': if (idx > 0) { e.preventDefault(); openTicket(S.items[idx - 1].id); scrollSel(); } break;
        case '/': e.preventDefault(); $('d-kw').focus(); break;
        case 'r': if (S.ticket) { e.preventDefault(); setKind('reply'); $('d-body').focus(); } break;
        case 'n': if (S.ticket) { e.preventDefault(); setKind('note'); $('d-body').focus(); } break;
        case 'a': if (S.ticket) { e.preventDefault(); update({ assignee: B.me.id }, SDL['assigned_to_you']); } break;
        case 'e': if (S.ticket) { e.preventDefault(); update({ status: 'resolved' }, SDL['resolved']); } break;
        case '\\': if (S.ticket) { e.preventDefault(); toggleSide(); } break;
        case '?': e.preventDefault(); $('d-help').classList.add('on'); break;
    }
});
function scrollSel() { setTimeout(function () { var el = document.querySelector('.d-item.sel'); if (el) { el.scrollIntoView({ block: 'nearest' }); } }, 30); }

// ---- go -----------------------------------------------------------------
renderFilters(); renderBulk();
load().then(function () { if (B.open) { openTicket(B.open); } else if (getComputedStyle($('d-detail')).display !== 'none' && S.items.length) { openTicket(S.items[0].id); } });
// Keep the list fresh without disturbing someone who is typing.
var poll = setInterval(function () { if (!document.body.contains(root)) { clearInterval(poll); return; } var b = $('d-body'); if (document.hidden || (b && document.activeElement === b)) { return; } load(true); }, 60000);
window.addEventListener('beforeunload', saveDraft);
})();
</script>
