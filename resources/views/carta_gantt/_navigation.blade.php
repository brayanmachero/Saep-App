<style>
.gantt-nav { display:flex; flex-wrap:wrap; gap:.35rem; padding:.5rem; margin-bottom:1rem; }
.gantt-nav a { display:inline-flex; align-items:center; gap:.45rem; padding:.55rem .8rem; border-radius:8px; color:var(--text-main); text-decoration:none; font-size:.875rem; font-weight:600; min-height:40px; }
.gantt-nav a:hover { background:var(--surface-color); }
.gantt-nav a[aria-current="page"], .gantt-nav a[aria-current="location"] { background:var(--surface-color); box-shadow:inset 0 -2px #f97316; color:var(--text-main); }
.gantt-nav a:focus-visible, .gantt-panel summary:focus-visible, .gantt-hero a:focus-visible { outline:2px solid #f97316; outline-offset:2px; }
.page-container .gantt-hero { display:flex; align-items:center; justify-content:space-between; flex-wrap:wrap; gap:1rem; padding:1.4rem 1.5rem; margin-bottom:1rem; border-radius:16px; background:linear-gradient(115deg,#142c4b,#204c69); color:#fff; }
.gantt-hero .page-heading { color:#fff; margin:0; overflow-wrap:anywhere; }
.gantt-hero .page-heading i { color:#fb923c; }
.gantt-hero .page-subheading { color:#d3e2ee; margin:.35rem 0 0; line-height:1.5; }
.gantt-hero .gantt-primary { background:#fff; border-color:#fff; color:#173653; box-shadow:none; text-decoration:none; }
.gantt-hero-actions { display:flex; flex-wrap:wrap; gap:.45rem; align-items:center; }
.gantt-hero-actions .sst-btn-outline { background:rgba(255,255,255,.1); border-color:rgba(255,255,255,.35); color:#fff; }
.gantt-hero-actions .sst-btn-outline:hover, .gantt-hero-actions .sst-btn-outline:focus-visible { background:rgba(255,255,255,.2); color:#fff; }
.gantt-filter { display:grid; grid-template-columns:repeat(auto-fit,minmax(min(155px,100%),1fr)); gap:.7rem; align-items:end; padding:1rem; }
.gantt-filter .filter-group { min-width:0; }
.gantt-filter .form-input { width:100%; min-width:0; }
.gantt-filter-actions { display:flex; flex-wrap:wrap; align-items:center; gap:.4rem; }
.gantt-filter-actions .btn-ghost, .gantt-filter-actions .btn-premium { white-space:nowrap; }
.gantt-panel summary { cursor:pointer; }
.gantt-panel .gantt-disclosure-icon { display:inline-block; margin-left:.25rem; }
.gantt-panel[open] .gantt-disclosure-icon { transform:rotate(180deg); }
.gantt-panel .sst-quick-actions-subtitle, .gantt-panel .sst-recent-activity-subtitle { display:block; }
.gantt-panel[open] summary { border-bottom:1px solid var(--surface-border); }
@media(max-width:680px) {
    .page-container .gantt-hero { padding:1rem; }
    .gantt-nav a { padding:.45rem .65rem; }
}
</style>
<nav class="glass-card gantt-nav" aria-label="Vistas de Carta Gantt">
    <a href="{{ route('carta-gantt.index') }}" @if(request()->routeIs('carta-gantt.index')) aria-current="page" @elseif(request()->routeIs('carta-gantt.show')) aria-current="location" @endif>
        <i class="bi bi-calendar3" aria-hidden="true"></i> Programas
    </a>
    @if($puedeAccesoGlobal ?? false)
        <a href="{{ route('carta-gantt.dashboard') }}" @if(request()->routeIs('carta-gantt.dashboard')) aria-current="page" @endif>
            <i class="bi bi-bar-chart-line" aria-hidden="true"></i> Resumen ejecutivo
        </a>
    @endif
    <a href="{{ route('carta-gantt.mis-tareas') }}" @if(request()->routeIs('carta-gantt.mis-tareas')) aria-current="page" @endif>
        <i class="bi bi-list-task" aria-hidden="true"></i> Mis tareas
    </a>
    <a href="{{ route('carta-gantt.notificaciones') }}" @if(request()->routeIs('carta-gantt.notificaciones')) aria-current="page" @endif>
        <i class="bi bi-envelope-check" aria-hidden="true"></i> Notificaciones
    </a>
</nav>
