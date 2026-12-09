<style>
    .tester-generation { color: var(--muted); font-size: .78rem; }
    .tester-generation > * { padding-inline: .75rem; }
    .tester-generation li { margin-block: .35rem; }
    .tester-collection-meta, .tester-response-meta { display: flex; flex-wrap: wrap; align-items: center; gap: .35rem; }
    .tester-collection-meta { padding: .35rem .75rem; }
    .tester-collection-meta span, .tester-response-meta > span {
        padding: .18rem .55rem; border: 1px solid var(--line); border-radius: 999px;
        background: var(--surface-alt); color: var(--muted); font-size: .75rem; font-weight: 600;
    }
    .tester-response-meta .tester-status[data-status="success"] { background: #e8f6ed; color: #176039; }
    .tester-response-meta .tester-status[data-status="error"] { background: #fbe9e7; color: #912f24; }
    .tester-response-meta .tester-status[data-status="redirect"] { background: #fff2d5; color: #785617; }
    .tester button.tester-refresh { font-size: 1.15rem; line-height: 1; align-self: stretch; }
    .tester-generation details { max-height: 18rem; overflow: auto; overflow-wrap: anywhere; }
    .tester-generation summary { cursor: pointer; }
    .tester-subgroup { padding: .45rem .75rem .15rem; font-weight: 600; }
    .tester-locked { padding: 0 .75rem; }

    .tester [x-cloak] { display: none !important; }
    .tester {
        --line: #e5dcd3; --muted: #78695b; --accent: #ff6c37; --paper: #fffdf9; --surface-alt: #f7f3ee;
        min-height: 79vh; padding: 1rem; color: #2b2219; font-size: .875rem;
        border: 1px solid var(--line); border-radius: 24px; box-shadow: 0 18px 40px rgba(62, 38, 16, .08);
        background: radial-gradient(circle at top right, rgba(255, 108, 55, .12), transparent 28%), linear-gradient(#fbf8f4, #f1ece5);
    }
    .tester button, .tester input { min-width: 0; color: inherit; border: 1px solid var(--line); background: var(--paper); border-radius: 9px; font: inherit; }
    .tester button { padding: .35rem .65rem; cursor: pointer; }
    .tester button:disabled { cursor: default; }
    .tester button[aria-pressed="true"] { background: #fae9df; }
    .tester input { padding: .37rem .55rem; }
    .tester label { margin: 0; font-size: .68rem; color: var(--muted); font-weight: 700; letter-spacing: .08em; text-transform: uppercase; }
    .tester label input { margin-top: .12rem; font-size: .82rem; font-weight: 500; letter-spacing: normal; }
    .tester-environment { display: grid; grid-template-columns: minmax(0, 4fr) minmax(0, 4fr) minmax(6rem, .7fr) minmax(6rem, .7fr) auto; align-items: end; gap: .55rem; padding: .65rem; margin-bottom: .85rem; background: var(--paper); border: 1px solid var(--line); border-radius: 18px; }
    .tester-errors { color: #992d24; margin-bottom: .5rem; }
    .tester-grid { display: grid; grid-template-columns: minmax(0, 1fr); gap: .9rem; }
    .tester-grid.tester-with-sidebar { grid-template-columns: minmax(13rem, 1fr) minmax(0, 3fr); }
    .tester-sidebar { min-width: 0; background: var(--paper); border: 1px solid var(--line); border-radius: 20px; overflow: hidden; box-shadow: 0 10px 24px rgba(57, 42, 29, .05); }
    .tester-search, .tester-toolbar { display: flex; gap: .35rem; align-items: center; padding: .4rem; border-bottom: 1px solid var(--line); }
    .tester-search input, .tester-toolbar input { flex: 1; width: 0; }
    .tester-search span { white-space: nowrap; color: var(--muted); font-size: .72rem; }
    .tester-tree { max-height: 76vh; overflow-y: auto; padding: .5rem; }
    .tester-tree .tester-group { border-bottom: 1px solid var(--line); padding: .3rem 0; }
    .tester button.tester-group-title { width: 100%; border-color: transparent; text-align: left; color: var(--muted); font-size: .72rem; text-transform: uppercase; font-weight: 750; padding: .2rem; cursor: pointer; }
    .tester-group-title span { float: right; }
    .tester-examples { display: flex; flex-wrap: wrap; gap: .35rem; margin-bottom: .5rem; }
    .tester-examples button { border-radius: 999px; }
    .tester-example-note { color: var(--muted); margin: 0 0 .5rem; }
    .tester button.tester-endpoint {
        display: flex; align-items: center; gap: .4rem; text-align: left; width: 100%; border-color: transparent; padding: .11rem .35rem;
    }
    .tester-endpoint span:nth-child(2) { flex: 1; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; font-size: .78rem; font-weight: 600; }
    .tester-endpoint small { color: var(--muted); }
    .tester button.tester-endpoint:hover, .tester button.tester-endpoint[aria-current] { background: #fff0e7; border-color: #f4c9b4; }
    .tester-method { display: inline-block; min-width: 3.1rem; text-align: center; padding: .08rem .45rem; border-radius: 1rem; color: white; background: #66717c; font-size: .66rem; font-weight: 800; }
    .tester-method[data-method="GET"] { background: #14845a; }
    .tester-method[data-method="POST"] { background: #a65c04; }
    .tester-method[data-method="PUT"], .tester-method[data-method="PATCH"] { background: #2564bc; }
    .tester-method[data-method="DELETE"] { background: #c53b40; }
    .tester-toolbar { background: var(--paper); border: 1px solid var(--line); border-radius: 20px; }
    .tester button.tester-send { color: white; background: #c84719; border-color: #c84719; font-weight: 700; padding-inline: 1.2rem; }
    .tester-display { display: flex; justify-content: flex-end; gap: .25rem; margin-block: .25rem; font-size: .72rem; }
    .tester-parameters { display: flex; flex-wrap: wrap; gap: .4rem; margin-bottom: .4rem; }
    .tester-editors { display: grid; grid-template-columns: minmax(0, 1fr); gap: .35rem; }
    .tester-editors.tester-split { grid-template-columns: repeat(2, minmax(0, 1fr)); }
    .tester-card { min-width: 0; background: var(--paper); border: 1px solid var(--line); border-radius: 20px; padding: .7rem; box-shadow: 0 10px 24px rgba(57, 42, 29, .05); }
    .tester-card-header { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: .35rem; margin-bottom: .4rem; }
    .tester-card h2 { margin: 0; font-size: .9rem; }
    .tester .tester-get-mode { display: flex; align-items: center; gap: .35rem; text-transform: none; letter-spacing: normal; }
    .tester .tester-get-mode input { width: auto; margin: 0; accent-color: var(--accent); }
    .tester-card small { color: var(--muted); }
    .tester-tabs { display: flex; gap: .15rem; font-size: .75rem; padding: .14rem; border-radius: 999px; background: var(--surface-alt); border: 1px solid var(--line); }
    .tester-tabs button, .tester-display button { border-radius: 999px; }
    .tester-card textarea, .tester-card pre {
        display: block; width: 100%; height: clamp(13rem, 21vh, 24rem); margin: 0; padding: .65rem;
        border: 1px solid #332b24; border-radius: 12px; background: #211b17; color: #f6ede1;
        white-space: pre-wrap; overflow-wrap: anywhere; overflow: auto; font-size: .82rem;
    }
    @media (max-width: 52rem) {
        .tester-environment { grid-template-columns: 1fr 1fr; }
        .tester-grid.tester-with-sidebar, .tester-editors.tester-split { grid-template-columns: minmax(0, 1fr); }
        .tester-tree { max-height: 30vh; }
    }
</style>
