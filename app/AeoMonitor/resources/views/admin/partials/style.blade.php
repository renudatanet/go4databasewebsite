{{-- AEO Monitor screens' styles. Inline so they deploy with the views; everything is scoped to .g4a.
     Same tokens as the Tracking screens, so the two modules look like one admin. --}}
<style>
.g4a{
  --ink:#16211a; --muted:#5f6c64; --faint:#8a968e; --line:#e2e8e3; --wash:#f5f8f5; --card:#fff;
  --accent:#3d7a1e; --accent-ink:#2c5c14; --accent-soft:#e7f1df; --accent-mid:#9cc57f;
  --crit:#b3412d; --crit-soft:#f8e6e2; --warn:#946000; --warn-soft:#fbf1dc; --info:#2a4f8f; --info-soft:#e8eef8;
  --radius:10px; --mono:ui-monospace,SFMono-Regular,Menlo,Consolas,monospace;
  color:var(--ink); font-size:14px; line-height:1.5;
}
.g4a *{box-sizing:border-box}
.g4a a{color:var(--accent-ink)}
.g4a a:hover{color:var(--accent)}
.g4a .num,.g4a td.n,.g4a th.n{font-variant-numeric:tabular-nums;text-align:right;white-space:nowrap}
.g4a-muted{color:var(--muted)}
.g4a-faint{color:var(--faint);font-size:12.5px}
.g4a-mono{font-family:var(--mono);font-size:12.5px}
.g4a h2{font-size:20px;font-weight:700;margin:0 0 4px}
.g4a-lead{color:var(--muted);margin:0 0 18px;max-width:780px}

.g4a-nav{display:flex;gap:2px;flex-wrap:wrap;border-bottom:1px solid var(--line);margin:0 0 18px}
.g4a-nav a{display:flex;align-items:center;gap:7px;padding:10px 14px;color:var(--muted);font-weight:600;border-bottom:2px solid transparent;margin-bottom:-1px;text-decoration:none}
.g4a-nav a:hover{color:var(--ink)}
.g4a-nav a.is-active{color:var(--accent-ink);border-bottom-color:var(--accent)}
.g4a-nav .g4a-count{font-size:11px;font-weight:700;background:var(--crit);color:#fff;border-radius:999px;padding:0 6px;line-height:17px}

.g4a-btn{display:inline-flex;align-items:center;gap:6px;height:34px;padding:0 14px;border-radius:7px;border:1px solid var(--accent);background:var(--accent);color:#fff!important;font-weight:600;font-size:13.5px;cursor:pointer;text-decoration:none!important;white-space:nowrap}
.g4a-btn:hover{background:var(--accent-ink);border-color:var(--accent-ink)}
.g4a-btn.is-quiet{background:#fff;color:var(--ink)!important;border-color:var(--line)}
.g4a-btn.is-quiet:hover{border-color:var(--accent-mid)}
.g4a-btn.is-danger{background:#fff;color:var(--crit)!important;border-color:#e9c3bb}
.g4a-btn.is-small{height:28px;padding:0 10px;font-size:12.5px}
.g4a-btn[disabled]{opacity:.55;cursor:not-allowed}
.g4a-btn:focus-visible,.g4a-nav a:focus-visible,.g4a a:focus-visible,.g4a summary:focus-visible{outline:2px solid var(--accent);outline-offset:2px}
.g4a-actions{display:flex;gap:8px;flex-wrap:wrap;align-items:center}

.g4a-grid{display:grid;gap:16px;grid-template-columns:repeat(12,minmax(0,1fr));margin-bottom:16px}
.g4a-span-12{grid-column:span 12}.g4a-span-8{grid-column:span 8}.g4a-span-6{grid-column:span 6}.g4a-span-4{grid-column:span 4}
@media (max-width:1199px){.g4a-span-8,.g4a-span-4{grid-column:span 12}}
@media (max-width:991px){.g4a-span-6{grid-column:span 12}}
.g4a-card{background:var(--card);border:1px solid var(--line);border-radius:var(--radius);min-width:0}
.g4a-card-head{display:flex;align-items:baseline;justify-content:space-between;gap:12px;padding:14px 16px 0}
.g4a-card-head h3{font-size:15px;font-weight:700;margin:0;color:var(--ink)}
.g4a-card-head a{font-size:13px;font-weight:600;white-space:nowrap}
.g4a-card-body{padding:12px 16px 16px}

.g4a-kpis{display:grid;gap:12px;grid-template-columns:repeat(4,minmax(0,1fr));margin-bottom:16px}
@media (max-width:991px){.g4a-kpis{grid-template-columns:repeat(2,minmax(0,1fr))}}
.g4a-kpi{background:var(--card);border:1px solid var(--line);border-radius:var(--radius);padding:12px 14px;min-width:0}
.g4a-kpi-label{font-size:12.5px;color:var(--muted);font-weight:600}
.g4a-kpi-value{font-size:28px;font-weight:700;letter-spacing:-.01em;font-variant-numeric:tabular-nums;line-height:1.2;margin-top:2px}
.g4a-kpi-foot{font-size:12px;color:var(--faint);margin-top:2px}
.g4a-kpi.is-crit .g4a-kpi-value{color:var(--crit)}
.g4a-kpi.is-good .g4a-kpi-value{color:var(--accent-ink)}
.g4a-kpi.is-warn .g4a-kpi-value{color:var(--warn)}
.g4a-spark{display:block;margin-top:6px;width:100%;height:30px}

.g4a-table-wrap{overflow-x:auto}
.g4a table{width:100%;border-collapse:collapse}
.g4a th{font-size:11.5px;font-weight:700;letter-spacing:.04em;text-transform:uppercase;color:var(--faint);padding:9px 12px;border-bottom:1px solid var(--line);text-align:left;white-space:nowrap;background:var(--wash)}
.g4a td{padding:10px 12px;border-bottom:1px solid var(--line);vertical-align:top}
.g4a tr:last-child td{border-bottom:0}
.g4a td.g4a-path{font-family:var(--mono);font-size:12.5px;max-width:320px;overflow-wrap:anywhere}
.g4a td.g4a-text{max-width:420px;overflow-wrap:anywhere}

.g4a-sev{display:inline-block;font-size:11px;font-weight:700;letter-spacing:.03em;text-transform:uppercase;padding:2px 8px;border-radius:999px;white-space:nowrap}
.g4a-sev.is-critical{background:var(--crit-soft);color:var(--crit)}
.g4a-sev.is-warning{background:var(--warn-soft);color:var(--warn)}
.g4a-sev.is-info{background:var(--info-soft);color:var(--info)}
.g4a-sev.is-good{background:var(--accent-soft);color:var(--accent-ink)}
.g4a-pill{display:inline-block;font-size:11.5px;font-weight:700;padding:2px 8px;border-radius:999px;background:var(--wash);color:var(--muted);white-space:nowrap}

.g4a-tabs{display:flex;gap:6px;flex-wrap:wrap;margin-bottom:12px}
.g4a-tabs a{padding:5px 12px;border-radius:999px;border:1px solid var(--line);background:#fff;color:var(--muted);font-weight:600;font-size:13px;text-decoration:none}
.g4a-tabs a.is-active{background:var(--accent);border-color:var(--accent);color:#fff}
.g4a-toolbar{display:flex;flex-wrap:wrap;gap:10px 12px;align-items:flex-end;margin-bottom:14px}
.g4a-toolbar select,.g4a-toolbar input{height:34px;border:1px solid var(--line);border-radius:7px;padding:0 10px;font-size:13.5px;background:#fff}

/* Issue: one row that opens to what / why / how / where */
.g4a-issue{border:1px solid var(--line);border-radius:var(--radius);background:var(--card);margin-bottom:8px}
.g4a-issue[open]{box-shadow:0 1px 0 rgba(0,0,0,.02),0 4px 14px rgba(22,33,26,.05)}
.g4a-issue summary{display:grid;grid-template-columns:auto minmax(0,1fr) auto;gap:6px 12px;align-items:baseline;padding:12px 16px;cursor:pointer;list-style:none}
.g4a-issue summary::-webkit-details-marker{display:none}
.g4a-issue-title{font-weight:650;min-width:0}
.g4a-issue-page{font-family:var(--mono);font-size:12px;color:var(--faint);white-space:nowrap;overflow:hidden;text-overflow:ellipsis;max-width:260px}
.g4a-issue-body{padding:0 16px 16px;display:grid;gap:12px;grid-template-columns:repeat(3,minmax(0,1fr))}
@media (max-width:991px){.g4a-issue-body{grid-template-columns:1fr}}
.g4a-issue-body section{background:var(--wash);border-radius:8px;padding:10px 12px;min-width:0}
.g4a-issue-body h4{font-size:11.5px;font-weight:700;letter-spacing:.05em;text-transform:uppercase;color:var(--faint);margin:0 0 4px}
.g4a-issue-body p{margin:0;overflow-wrap:anywhere;white-space:pre-line}
.g4a-issue-foot{grid-column:1/-1;display:flex;flex-wrap:wrap;gap:8px 16px;align-items:center;justify-content:space-between}
.g4a-mute{display:flex;gap:6px;align-items:center}
.g4a-mute input{height:28px;border:1px solid var(--line);border-radius:6px;padding:0 8px;font-size:12.5px;width:220px}

/* Score dial */
.g4a-score{display:flex;gap:16px;align-items:center}
.g4a-dial{--v:0;width:92px;height:92px;border-radius:50%;flex:none;display:grid;place-items:center;
  background:conic-gradient(var(--dial,var(--accent)) calc(var(--v)*1%),var(--line) 0)}
.g4a-dial span{width:72px;height:72px;border-radius:50%;background:#fff;display:grid;place-items:center;font-size:26px;font-weight:800;font-variant-numeric:tabular-nums}

.g4a-alert{display:flex;gap:10px;align-items:flex-start;padding:9px 12px;border-radius:8px;margin-bottom:6px;background:var(--wash)}
.g4a-alert.is-warning{background:var(--warn-soft)}
.g4a-alert.is-good{background:var(--accent-soft)}
.g4a-alert.is-info{background:var(--info-soft)}

.g4a-grid-answers td{text-align:center;vertical-align:middle}
.g4a-grid-answers td:first-child{text-align:left}
.g4a-cell{display:inline-flex;gap:3px;align-items:center;text-decoration:none!important}
.g4a-dot{width:10px;height:10px;border-radius:50%;background:var(--line);display:inline-block}
.g4a-dot.is-on{background:var(--accent)}
.g4a-dot.is-bad{background:var(--crit)}
.g4a-dot.is-mid{background:#d5a33a}

.g4a-empty{padding:28px 16px;text-align:center;color:var(--muted)}
.g4a-empty strong{display:block;color:var(--ink);font-size:15px;margin-bottom:4px}

.g4a-form fieldset{background:var(--card);border:1px solid var(--line);border-radius:var(--radius);padding:16px 18px 6px;margin-bottom:16px}
.g4a-form legend{font-size:15px;font-weight:700;padding:0 6px;width:auto;margin:0}
.g4a-form .g4a-help{font-size:12.5px;color:var(--faint);margin:2px 0 0}
.g4a-form .form-group{margin-bottom:14px}
.g4a-form label{font-weight:600;margin-bottom:4px}
.g4a-form textarea{font-family:var(--mono);font-size:12.5px}
.g4a-key{display:flex;gap:8px;align-items:center;flex-wrap:wrap}
.g4a-key .form-control{max-width:420px}
.g4a-answer{white-space:pre-wrap;overflow-wrap:anywhere;background:var(--wash);border-radius:8px;padding:14px 16px;max-height:560px;overflow:auto}
mark.g4a-hit{background:#fff0a8;padding:0 2px;border-radius:3px}
</style>
