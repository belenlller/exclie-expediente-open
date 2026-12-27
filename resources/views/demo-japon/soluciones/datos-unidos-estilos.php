    /* Shared by the standalone page and by the site that hosts the tab. Colours with a meaning, always with words beside them:
       kept (green), waiting for a person (amber), lost (grey), wrong (red). */
    :root { --kept: #0a8068; --wait: #c77700; --lost: #c9ced4; --wrong: #c0341d; }
    @media (prefers-color-scheme: dark) { :root { --kept: #2fa287; --wait: #c98500; --lost: #4a545e; --wrong: #f0755c; } }
    .du h3 { font-size: 1rem; margin: 0 0 6px; } .du .lema { font-size: 1.2rem; line-height: 1.5; margin: 14px 0; } .du .chico { font-size: .85rem; color: var(--suave); }
    .du .dos { display: grid; gap: 14px; grid-template-columns: 1fr 1fr; } .du .tres { display: grid; gap: 14px; grid-template-columns: repeat(3, 1fr); } .du .dos > section, .du .tres > section { margin: 0; min-width: 0; }
    .du .grande { font-size: 3.4rem; font-weight: 700; line-height: 1.1; font-variant-numeric: tabular-nums; } .du .rango { font-size: clamp(1.7rem, 4.6vw, 2.9rem); white-space: nowrap; } .du .rojo { color: var(--wrong); } .du .verde { color: var(--kept); }
    .du .cuadros { display: flex; flex-wrap: wrap; gap: 3px; margin: 12px 0 8px; } .du .cuadros i { width: 13px; height: 13px; border-radius: 3px; background: var(--lost); } .du .cuadros i.x { background: var(--wrong); }
    .du .clave { display: flex; flex-wrap: wrap; gap: 4px 18px; font-size: .85rem; color: var(--suave); } .du .clave span::before { content: ""; display: inline-block; width: 11px; height: 11px; border-radius: 3px; margin-right: 6px; background: var(--c); }
    .du .camino { display: grid; grid-template-columns: 1fr 34px 1fr 34px 1.25fr; align-items: stretch; margin: 10px 0 18px; } .du .paso { border: 1px solid var(--linea); border-radius: 12px; padding: 12px 14px; min-width: 0; }
    .du .paso .chico { display: block; } .du .paso b { font-size: 1.15rem; } .du .paso.mal-fin { border: 2px solid var(--wrong); } .du .paso.bien-fin { border: 2px solid var(--kept); }
    .du .num-grande { display: block; font: 700 1.45rem/1.3 ui-monospace, Menlo, Consolas, monospace; letter-spacing: .04em; } .du .num-grande mark { background: var(--wrong); color: var(--hoja); border-radius: 4px; padding: 0 2px; }
    .du .flecha { position: relative; } .du .flecha::before { content: ""; position: absolute; left: 3px; right: 3px; top: 50%; border-top: 2px solid var(--linea); }
    .du .flecha::after { content: ""; position: absolute; width: 10px; height: 10px; top: calc(50% - 4px); left: 2px; border-radius: 50%; background: var(--c); animation: du-viaja 2.4s ease-in-out infinite; }
    @keyframes du-viaja { 0% { left: 2px; opacity: 0; } 20% { opacity: 1; } 80% { opacity: 1; } 100% { left: calc(100% - 12px); opacity: 0; } }
    .du .sello { display: inline-block; border-radius: 999px; padding: 2px 12px; font-weight: 700; font-size: .92rem; border: 2px solid var(--c); } .du .ficha { border-top: 1px solid var(--linea); padding: 8px 0; font-size: .92rem; overflow-wrap: anywhere; } .du .ficha b { font-size: 1.05rem; }
    .du .barra-fila { display: grid; grid-template-columns: 13em 1fr 4.5em; gap: 10px; align-items: center; padding: 5px 0; font-size: .92rem; } .du .barra-fila > span:last-child { text-align: right; font-variant-numeric: tabular-nums; font-weight: 600; }
    .du .barra { height: 14px; border-radius: 0 4px 4px 0; background: color-mix(in srgb, var(--linea) 45%, transparent); overflow: hidden; } .du .barra i { display: block; height: 100%; min-width: 2px; border-radius: 0 4px 4px 0; background: var(--c); }
    .du form.filtros { display: grid; grid-template-columns: .65fr 1fr 1fr 1.15fr auto; gap: 12px; align-items: end; } .du .filtros label { font-size: .85rem; color: var(--suave); min-width: 0; }
    .du select { display: block; width: 100%; font: inherit; font-size: 1rem; color: var(--texto); background: var(--fondo); border: 1px solid var(--linea); border-radius: 8px; padding: 8px; margin-top: 4px; } .du select:focus-visible { outline: 3px solid var(--acento); outline-offset: 2px; }
    .du .embudo { display: grid; grid-template-columns: 12.5em 1fr; gap: 4px 14px; align-items: center; } .du .embudo .tramo { display: flex; gap: 2px; height: 30px; } .du .embudo .tramo i { border-radius: 4px; min-width: 3px; animation: du-crece .7s ease-out; transform-origin: left; }
    @keyframes du-crece { from { transform: scaleX(0); } } .du .embudo .nota { grid-column: 2; font-size: .85rem; color: var(--suave); padding-bottom: 8px; } .du .embudo .cuantos { font-size: 1.25rem; font-weight: 700; font-variant-numeric: tabular-nums; }
    .du svg { display: block; width: 100%; height: auto; } .du svg text { fill: var(--suave); font-size: 12px; } .du .caso-fila { border-top: 1px solid var(--linea); padding: 8px 0; }
    @media (max-width: 760px) {
        .du .dos, .du .tres { grid-template-columns: 1fr; } .du .camino { grid-template-columns: 1fr; } .du .flecha { height: 26px; }
        .du .flecha::before { left: 50%; right: auto; top: 2px; bottom: 2px; border-top: 0; border-left: 2px solid var(--linea); } .du .flecha::after { left: calc(50% - 4px); animation-name: du-baja; } @keyframes du-baja { 0% { top: 0; opacity: 0; } 30% { opacity: 1; } 100% { top: calc(100% - 10px); opacity: 0; } }
        .du form.filtros { grid-template-columns: 1fr 1fr; } .du .filtros .boton { grid-column: 1 / -1; } .du .embudo { grid-template-columns: 1fr; } .du .embudo .nota { grid-column: 1; } .du .barra-fila { grid-template-columns: 9em 1fr 4em; } .du .cuadros i { width: 11px; height: 11px; }
    }
    @media (prefers-reduced-motion: reduce) { .du *, .du *::after { animation: none !important; } .du .flecha::after { left: 50%; } }
