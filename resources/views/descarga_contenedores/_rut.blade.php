@once
<script src="{{ asset('js/contenedores-rut.js') }}?v=20261215b"></script>
<style>
.rut-picker { min-width:0; margin:.65rem 0; border:1px solid var(--surface-border); border-radius:10px; padding:.8rem; background:rgba(70,115,190,.045); font-size:.85rem; color:var(--text-main); }
.rut-picker [hidden] { display:none !important; }
.rut-picker > label { display:block; width:100%; }
.rut-picker textarea.form-control { display:block; width:100%; height:auto; min-height:4.8rem; margin:.35rem 0; resize:vertical; font:inherit; line-height:1.45; }
.rut-picker small { display:block; color:var(--text-muted); line-height:1.45; }
.rut-picker .rut-actions { display:flex; flex-wrap:wrap; align-items:center; gap:.5rem; justify-content:space-between; }
.rut-picker .rut-actions:not(:has([hidden])) { margin-top:.4rem; }
.rut-picker .rut-warning { overflow-wrap:anywhere; color:var(--text-main); font-weight:600; max-height:5rem; overflow:auto; }
.rut-picker .rut-results { max-height:14rem; overflow:auto; margin:.5rem 0; border-block:1px solid var(--surface-border); }
.rut-picker .rut-results label,.rut-picker .rut-actions label { display:flex; gap:.6rem; align-items:center; cursor:pointer; padding:.45rem .25rem; margin:0; }
.rut-picker .rut-results label:has(:checked) { background:rgba(37,120,210,.10); }
.rut-picker input[type=checkbox] { width:1rem; height:1rem; flex-shrink:0; }
.rut-picker span { overflow-wrap:anywhere; }
</style>
@endonce
