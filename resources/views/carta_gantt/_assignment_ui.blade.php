@once
<style>
.gantt-assignment-panel{margin-bottom:1.25rem;scroll-margin-top:5rem}
.gantt-assignment-panel h3{margin:0 0 .3rem;font-size:1rem}
.gantt-field-help{display:block;font-size:.82rem;color:var(--text-muted);line-height:1.4;margin:.35rem 0}
.gantt-field-help[hidden],.gantt-person-search[hidden],.gantt-team-person[hidden]{display:none!important}
.gantt-person-fields{display:grid;gap:.4rem;min-width:0}
.gantt-person-fields>*{min-width:0;width:100%}
.gantt-team-title{display:flex;align-items:baseline;justify-content:space-between;gap:.5rem;flex-wrap:wrap}
.gantt-team-title h4{margin:0;font-size:.9rem}
.gantt-team{margin:1rem 0 0;padding:.9rem;border:1px solid var(--surface-border);border-radius:12px}
.gantt-team-roster{max-height:12rem;overflow:auto;margin-top:.5rem;padding:.25rem;border:1px solid var(--surface-border);border-radius:9px}
.gantt-team-person{display:flex;align-items:center;gap:.6rem;padding:.5rem;border-radius:7px;cursor:pointer}
.gantt-team-person:has(:checked){background:var(--surface-color)}
.gantt-team-person span{min-width:0;overflow-wrap:anywhere}
.gantt-team-person strong{display:block;font-size:.88rem}
.gantt-team-person small[hidden]{display:none}
.gantt-team-person small{display:block;color:var(--text-muted);font-size:.78rem}
.gantt-team-selected{display:flex;flex-wrap:wrap;gap:.4rem;margin:.5rem 0;padding:0;list-style:none}
.gantt-team-selected li{padding:.25rem .55rem;background:var(--surface-color);border:1px solid var(--surface-border);border-radius:999px;font-size:.78rem;color:var(--text-main)}
.gantt-owner-needed{display:inline-flex;align-items:center;gap:.25rem;padding:.18rem .42rem;border-radius:7px;background:rgba(245,158,11,.12);color:#92400e;font-size:.72rem;font-weight:700}
body.dark-mode .gantt-owner-needed{color:#fcd34d}
.gantt-owner-source{display:block;color:var(--text-muted);font-size:.72rem;overflow-wrap:anywhere}
.gantt-dialog{inset:0;margin:auto;padding:0;color:var(--text-main);background:var(--surface-color);border:1px solid var(--surface-border);border-radius:14px;width:min(640px,calc(100vw - 2rem));max-height:88dvh;box-shadow:0 16px 50px rgba(15,23,42,.25);overflow:hidden}
.gantt-dialog::backdrop{background:rgba(15,23,42,.55)}
.gantt-dialog form{display:flex;flex-direction:column;max-height:88dvh}
.gantt-dialog .sst-modal-header,.gantt-dialog .gantt-dialog-footer{flex-shrink:0;background:var(--surface-color)}
.gantt-dialog .sst-modal-body{overflow:auto;min-height:0}
.gantt-dialog-footer{display:flex;justify-content:flex-end;align-items:center;flex-wrap:wrap;gap:.5rem;padding:.75rem 1rem;border-top:1px solid var(--surface-border)}
.gantt-dialog legend{color:var(--text-main);font-weight:700;font-size:.875rem}
.gantt-edit-details{padding:.65rem 0;margin-top:.65rem;border-top:1px solid var(--surface-border)}
.gantt-edit-details summary{cursor:pointer;font-size:.875rem;font-weight:700;margin-bottom:.6rem}
.gantt-batch-bar{display:flex;align-items:center;flex-wrap:wrap;gap:.5rem;padding:.75rem .85rem;margin:-.4rem 0 1rem}
.gantt-batch-bar[hidden],.gantt-batch-panel[hidden],.gantt-batch-select[hidden]{display:none}
.gantt-batch-panel{display:flex;align-items:center;flex-wrap:wrap;gap:.5rem;flex:1 1 300px}
.gantt-batch-bar strong{margin-right:auto;font-size:.875rem}
.gantt-review-list{margin:.4rem 0 .85rem;padding-left:1.4rem;max-height:11rem;overflow:auto;font-size:.82rem}
.gantt-review-list small{display:block;color:var(--text-muted)}
#ganttImportTitle,#pdfReportModalTitle{margin:0;font-size:1.05rem}
#importModal .sst-modal-header p,#pdfReportModal .sst-modal-header p{margin:.25rem 0 0;color:var(--text-muted);font-size:.83rem}
.gantt-file-input{width:100%;min-width:0;overflow:hidden;white-space:normal}
.gantt-file-input::file-selector-button{border:1px solid var(--surface-border);background:var(--surface-color);color:var(--text-main);border-radius:7px;padding:.45rem .6rem;margin-right:.6rem;cursor:pointer;font:inherit}
.gantt-import-note{border:1px solid var(--surface-border);border-left:3px solid #f97316;border-radius:8px;padding:.65rem .75rem;font-size:.83rem;color:var(--text-main);margin:.75rem 0 0}
.gantt-import-note i{margin-right:.25rem;color:var(--accent-color)}
.gantt-csv-fields{margin:.55rem 0;font-size:.83rem}
.gantt-csv-fields dt{font-weight:650}
.gantt-csv-fields dd{margin:0 0 .55rem;color:var(--text-muted)}
.gantt-import-result{display:flex;justify-content:space-between;align-items:flex-start;flex-wrap:wrap;gap:.75rem;margin:0 0 1rem;padding:1rem;border-left:3px solid var(--accent-color)}
.gantt-import-result h3{font-size:1rem;margin:0 0 .3rem}
.gantt-import-result p,.gantt-import-result details{font-size:.85rem;margin:0;color:var(--text-muted)}
.gantt-import-result details{margin-top:.45rem}
.gantt-import-result summary{cursor:pointer;font-weight:700}
 .gantt-more-actions{position:relative}
.gantt-more-actions summary{cursor:pointer;list-style:none}
.gantt-more-actions summary::-webkit-details-marker{display:none}
.gantt-more-options{position:absolute;z-index:5;inset:auto 0 auto auto;min-width:max-content;display:grid;gap:.3rem;padding:.4rem;margin-top:.3rem;background:var(--surface-color);border:1px solid var(--surface-border);border-radius:10px;box-shadow:var(--shadow-md)}
.gantt-hero .gantt-more-options .sst-btn-outline{color:var(--text-main);background:var(--surface-color);border-color:transparent;justify-content:flex-start;text-decoration:none}
.gantt-hero .gantt-more-options .sst-btn-outline:hover{background:var(--bg-color)}
@media(max-width:680px){.gantt-more-options{inset:auto auto auto 0}}
.gantt-dialog-footer button:disabled{opacity:.48;cursor:default;box-shadow:none}
.gantt-create-actions{display:flex;align-items:center;justify-content:space-between;flex-wrap:wrap;gap:.6rem}
.gantt-create-actions p{flex:1 1 230px;margin:0}
.gantt-create-actions>div{display:flex;align-items:center;flex-wrap:wrap;gap:.55rem}
</style>
<script>
(() => {
    const normalize = value => value.normalize('NFD').replace(/[̀-ͯ]/g, '').toLocaleLowerCase('es').trim();

    for (const field of document.querySelectorAll('[data-person-field]')) {
        const input = field.querySelector('[data-person-query]');
        const select = field.querySelector('select');
        const result = field.querySelector('[data-person-result]');
        const options = [...select.options].slice(1);
        const labels = options.map(option => normalize(option.textContent));
        const filter = () => {
            const terms = normalize(input.value).split(/\s+/).filter(Boolean);
            let matches = 0;
            options.forEach((option, index) => {
                const match = terms.every(term => labels[index].includes(term));
                option.hidden = !match && !option.selected;
                matches += Number(match);
            });
            result.hidden = terms.length === 0;
            result.textContent = matches ? matches + ' coincidencias' : 'No se encontraron personas';
        };
        if (options.length > 5) input.hidden = false;
        input.addEventListener('input', filter);
        input.addEventListener('keydown', event => {
            if (event.key === 'Enter') {
                event.preventDefault();
                select.focus();
            }
        });
        select.addEventListener('change', filter);
        field.addEventListener('reset-person-search', () => {
            input.value = '';
            filter();
        });
    }

    for (const team of document.querySelectorAll('[data-team-field]')) {
        const input = team.querySelector('[data-team-query]');
        const lead = team.closest('section').querySelector('select[name="responsable_id"]');
        const roster = [...team.querySelectorAll('.gantt-team-person')];
        const list = team.querySelector('[data-team-selected]');
        const count = team.querySelector('[data-team-count]');
        const result = team.querySelector('[data-team-results]');
        const search = () => {
            const terms = normalize(input.value).split(/\s+/).filter(Boolean);
            let visible = 0;
            for (const row of roster) {
                row.hidden = !terms.every(term => normalize(row.textContent).includes(term));
                if (!row.hidden) visible++;
            }
            result.hidden = visible > 0;
        };
        const refresh = () => {
            const members = [];
            list.replaceChildren();
            for (const row of roster) {
                const checkbox = row.querySelector('input');
                const isLead = checkbox.value === lead.value;
                if (isLead && !checkbox.disabled) {
                    checkbox.dataset.manualSelection = String(checkbox.checked);
                    checkbox.checked = true;
                } else if (!isLead && checkbox.disabled) {
                    checkbox.checked = checkbox.dataset.manualSelection === 'true';
                }
                checkbox.disabled = isLead;
                row.querySelector('[data-lead-mark]').hidden = !isLead;
                if (checkbox.checked || isLead) {
                    members.push(row.querySelector('strong').textContent.trim() + (isLead ? ' · Responsable del programa' : ''));
                }
            }
            for (const member of members) {
                const item = document.createElement('li');
                item.textContent = member;
                list.append(item);
            }
            count.textContent = members.length === 1 ? '1 persona en el equipo' : members.length + ' personas en el equipo';
        };
        input.hidden = false;
        input.addEventListener('input', search);
        input.addEventListener('keydown', event => {
            if (event.key === 'Enter') event.preventDefault();
        });
        team.addEventListener('change', refresh);
        lead.addEventListener('change', refresh);
        refresh();
    }
})();
</script>
@endonce
