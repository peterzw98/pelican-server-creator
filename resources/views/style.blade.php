<style>
.sc{--sc-card:#fff;--sc-line:var(--gray-300);--sc-soft:var(--gray-600);--sc-fill:var(--gray-100);--sc-tint:color-mix(in oklab,var(--primary-500) 10%,transparent);--sc-link:var(--primary-700);--sc-ok:var(--success-700);--sc-warn:var(--warning-700);--sc-bad:var(--danger-700)}
.dark .sc{--sc-card:var(--gray-900);--sc-line:var(--gray-700);--sc-soft:var(--gray-400);--sc-fill:var(--gray-800);--sc-link:var(--primary-400);--sc-ok:var(--success-400);--sc-warn:var(--warning-400);--sc-bad:var(--danger-400)}
.sc *{min-width:0}
.sc h2{font-size:1.125rem;font-weight:600;line-height:1.3;margin-bottom:.25rem}
.sc p{max-width:68ch}
.sc-soft{color:var(--sc-soft)}.sc-small{font-size:.875rem}
.sc-make{display:grid;grid-template-columns:minmax(0,1fr) 19rem;gap:2.25rem;align-items:start}
.sc-step{margin-bottom:2rem}
.sc-games,.sc-plans{display:grid;grid-template-columns:repeat(auto-fill,minmax(10.5rem,1fr));gap:.625rem;margin-top:.75rem}
.sc-pick{border:1px solid var(--sc-line);background:var(--sc-card);border-radius:.625rem;text-align:start;padding:.75rem;min-height:2.75rem;cursor:pointer}
.sc-pick:hover:not(:disabled){border-color:var(--sc-soft)}
.sc-pick[aria-pressed=true]{border-color:var(--primary-500);box-shadow:inset 0 0 0 1px var(--primary-500);background:var(--sc-tint)}
.sc-pick:disabled{cursor:not-allowed;color:var(--sc-soft)}
.sc :is(button,a,input,select):focus-visible{outline:3px solid var(--primary-500);outline-offset:2px}
.sc-games .sc-pick{display:grid;gap:.5rem;font-weight:600}
.sc-tile{width:2.75rem;height:2.75rem;border-radius:.5rem;object-fit:contain;display:grid;place-items:center;font-weight:700;flex:none}
span.sc-tile{background:var(--sc-fill)}
.sc-row2{display:flex;flex-wrap:wrap;gap:.5rem;margin:.75rem 0}
.sc-kinds{display:grid;grid-template-columns:repeat(auto-fill,minmax(13rem,1fr));gap:.5rem;margin:.75rem 0}
.sc-kinds .sc-pick{display:flex;gap:.75rem;align-items:center}.sc-kinds .sc-tile{width:2rem;height:2rem;font-size:.875rem}.sc-kinds .sc-pick b{display:block;font-weight:600}
.sc label{font-weight:500;display:block;margin-bottom:.375rem}
.sc :is(input[type=text],input[type=search],input[type=password],select){width:100%;min-height:2.75rem;border-radius:.5rem;border:1px solid var(--sc-line);background-color:var(--sc-card);color:inherit;padding:0 .75rem;font-size:1rem}
.sc select{padding-right:2.25rem;max-width:22rem}
.sc ::placeholder{color:var(--sc-soft);opacity:1}
.sc-fields{display:grid;gap:1rem;margin-top:1rem}
.sc-list{border:1px solid var(--sc-line);border-radius:.625rem;background:var(--sc-card);margin-top:.625rem;max-height:21rem;overflow:auto}
.sc-list>button{display:grid;grid-template-columns:2.75rem minmax(0,1fr);gap:.75rem;align-items:center;width:100%;text-align:start;border-bottom:1px solid var(--sc-line);padding:.625rem .75rem;cursor:pointer}
.sc-list>button:last-child{border:0}.sc-list>button:hover{background:var(--sc-fill)}
.sc-list>button[aria-pressed=true]{background:var(--sc-tint);box-shadow:inset 0 0 0 2px var(--primary-500)}
.sc-list b{display:block;font-weight:600;line-height:1.3}.sc-list p{padding:1rem}
.sc-plans .sc-pick,.sc-plan{display:flex;flex-direction:column;padding:.875rem}
.sc-plans strong{font-size:1.625rem;line-height:1.1;margin:.375rem 0 .5rem;font-variant-numeric:tabular-nums}
.sc-tag{margin-top:.625rem;font-weight:600;font-size:.875rem}
.sc-ok{color:var(--sc-ok)}.sc-warn{color:var(--sc-warn)}.sc-bad{color:var(--sc-bad)}.sc-link{color:var(--sc-link)}
a.sc-link{font-weight:500;text-decoration:underline;text-underline-offset:3px}
.sc aside{position:sticky;top:5.5rem;background:var(--sc-card);border:1px solid var(--sc-line);border-radius:.75rem;padding:1.25rem}
.sc aside dl{display:grid;gap:.5rem;margin:.75rem 0 1.25rem}.sc aside dl div{display:flex;justify-content:space-between;gap:1rem}
.sc dt{color:var(--sc-soft)}.sc dd{text-align:end;font-weight:500;overflow-wrap:anywhere}
.sc-bar{height:.5rem;background:var(--sc-fill);border-radius:.25rem;overflow:hidden;display:flex;margin:.375rem 0}
.sc-bar i{background:var(--primary-600)}.sc-bar i+i{background:var(--primary-300)}
.sc-part{padding:1.625rem 0;border-top:1px solid var(--sc-line)}.sc-part:first-of-type{border:0;padding-top:0}
.sc-part>.sc-go{margin-top:.875rem}
.sc-rows{background:var(--sc-card);border:1px solid var(--sc-line);border-radius:.75rem}
.sc-rows>div{display:grid;grid-template-columns:2.75rem minmax(0,1fr) auto;gap:1rem;align-items:center;padding:1rem;border-bottom:1px solid var(--sc-line)}
.sc-rows>div:last-child{border:0}.sc-rows h2{margin:0;font-size:1rem;overflow-wrap:anywhere}
.sc-empty{padding:1.75rem 1rem}
.sc-foot{display:flex;flex-wrap:wrap;gap:.75rem 1.5rem;align-items:center;justify-content:space-between}
.sc-foot>div{display:flex;flex-wrap:wrap;gap:.5rem 1rem;align-items:center}
.sc-nodes{display:grid;grid-template-columns:repeat(auto-fill,minmax(17rem,1fr));gap:1.75rem;margin-bottom:2rem}
.sc-num{display:flex;justify-content:space-between;gap:.5rem;font-size:.875rem;font-variant-numeric:tabular-nums;margin-top:.75rem}
.sc table{width:100%;font-variant-numeric:tabular-nums}.sc :is(th,td){text-align:start;padding:.75rem .625rem .75rem 0;border-bottom:1px solid var(--sc-line)}.sc th{color:var(--sc-soft);font-weight:500;font-size:.875rem}
@media(max-width:64rem){.sc-make{grid-template-columns:minmax(0,1fr);gap:0}.sc aside{position:static}}
@media(max-width:40rem){.sc-games,.sc-plans{grid-template-columns:repeat(2,minmax(0,1fr))}.sc-kinds{grid-template-columns:minmax(0,1fr)}.sc-rows>div{grid-template-columns:2.75rem minmax(0,1fr)}.sc-rows>div>:nth-child(n+3){grid-column:1/-1}}
</style>
