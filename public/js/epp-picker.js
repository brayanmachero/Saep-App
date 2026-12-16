(() => {
    const $ = id => document.getElementById(id);
    const norm = value => String(value ?? '').normalize('NFD').replace(/[\u0300-\u036f]/g,'').toLowerCase();
    window.eppPicker = function(key, options, onPick, current) {
        const root = $('picker-'+key), input = $(key+'-search'), list = $(key+'-list');
        const panel = root.querySelector('.picker-panel');
        let results = [], active = -1, selected = current?.name || '';
        input.value = selected;

        function highlight(index) {
            list.children[active]?.setAttribute('aria-selected','false');
            active = index;
            const option = list.children[active];
            if (!option) return input.removeAttribute('aria-activedescendant');
            option.setAttribute('aria-selected','true');
            input.setAttribute('aria-activedescendant',option.id);
            option.scrollIntoView({block:'nearest'});
        }

        function show() {
            const words = norm(input.value === selected ? '' : input.value).split(/\s+/).filter(Boolean);
            results = options().filter(o => words.every(w => norm(o.name+' '+(o.keywords || '')).includes(w)));
            list.replaceChildren(...results.map((item,index) => {
                const option = document.createElement('div');
                option.id = key+'-option-'+index;
                option.setAttribute('role','option');
                option.textContent = item.name;
                option.addEventListener('mousedown',e=>e.preventDefault());
                option.addEventListener('click',()=>choose(item));
                return option;
            }));
            panel.hidden = false;
            input.setAttribute('aria-expanded','true');
            root.querySelector('.picker-empty').hidden = !!results.length;
            list.scrollTop = 0;
            highlight(-1);
        }

        function close() {
            input.setCustomValidity('');
            input.value = selected;
            panel.hidden = true;
            input.setAttribute('aria-expanded','false');
            input.removeAttribute('aria-activedescendant');
        }

        function choose(item) {
            selected = key === 'variante' ? '' : item.name;
            close();
            onPick(item);
        }

        root.querySelector('.picker-control').addEventListener('click', e=>{
            if(e.target!==input && !input.disabled) {
                if(!panel.hidden) close();
                else { input.focus(); if(panel.hidden) show(); }
            }
        });
        input.addEventListener('focus',()=>{ input.select(); show(); });
        input.addEventListener('click',()=>{ if (panel.hidden) show(); if (selected===input.value) input.select(); });
        input.addEventListener('input', () => {
            if (key !== 'variante') input.setCustomValidity(input.value===selected ? '' : 'Elige un centro de la lista.');
            show();
        });
        input.addEventListener('keydown', e => {
            if(e.key==='Escape') { close(); return; }
            if(e.key==='Enter') {
                e.preventDefault();
                if(panel.hidden) show();
                else if(results.length) choose(results[Math.max(0,active)]);
                return;
            }
            if(!['ArrowDown','ArrowUp'].includes(e.key)) return;
            e.preventDefault();
            if(panel.hidden) show();
            if(results.length) highlight(e.key==='ArrowDown' ? (active+1)%results.length : active<=0 ? results.length-1 : active-1);
        });
        root.addEventListener('focusout',e=>{
            if(e.relatedTarget && !root.contains(e.relatedTarget)) close();
        });
        document.addEventListener('pointerdown', e=>{if(!root.contains(e.target)) close();});
        root.querySelectorAll('select').forEach(el=>el.addEventListener('change',show));
        input.form?.addEventListener('reset',close);
        return close;
    }

})();
