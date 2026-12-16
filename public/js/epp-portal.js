(() => {
    const $ = id => document.getElementById(id);
    const label = item => [item.nombre, ['estandar','na','n/a'].includes(item.talla?.trim().toLowerCase()) ? '' : item.talla?.trim()].filter(Boolean).join(' · ');
    const centers = window.eppCenters.map(c => ({
        id: c.id, name: [c.codigo_origen, c.nombre].filter(Boolean).join(' · ')
    }));
    let available = [], shown = [], suggestions = [];

    function update() {
        const rows = [...$('lineas').children];
        const extra = $('insumos').value.trim();
        $('extras').hidden = !extra;
        $('extras').querySelector('p').textContent = extra;
        $('vacio').hidden = !!(rows.length || extra);
        $('count').textContent = rows.length;
        $('units').textContent = rows.reduce((n,row)=>n+Number(row.querySelector('input').value),0).toLocaleString('es-CL');
        $('enviar').disabled = !rows.length && !extra;
        for(const row of rows) {
            const input = row.querySelector('input');
            const invalid = !available.some(item=>input.id==='q-'+item.id);
            const message = invalid ? 'No disponible para este centro. Quita el artículo o cambia de centro.' : '';
            input.setCustomValidity(message);
            row.querySelector('small').textContent = message;
        }
    }

    function add(item,quantity) {
        if(!item) return;
        const key='q-'+item.id, prev=$(key);
        if(prev) {
            prev.focus();
            prev.select();
            $('aviso').textContent='El artículo ya está en tu pedido. Ajusta su cantidad.';
            return;
        }
        const row=document.createElement('div');
        row.className='line';
        const title=document.createElement('span');
        title.textContent=label(item);
        title.append(document.createElement('small'));
        const q=document.createElement('input');
        Object.assign(q,{type:'number',min:'1',max:'99999',step:'1',required:true,name:'cantidades['+item.id+']',id:key,value:quantity});
        q.setAttribute('aria-label','Cantidad de '+label(item));
        q.oninput=update;
        const remove=document.createElement('button');
        remove.type='button';
        remove.textContent='×';
        remove.title='Quitar '+label(item);
        remove.setAttribute('aria-label',remove.title);
        remove.onclick=()=>{row.remove();$('aviso').textContent='';update();};
        row.append(title,q,remove);
        $('lineas').append(row);
        update();
    }

    const refreshArticles = window.eppPicker('variante',()=>shown.filter(i=>
        (!$('categoria').value || $('categoria').value===i.categoria) &&
        (!$('talla').value || $('talla').value===i.talla)
    ).map(i=>({item:i,name:label(i),keywords:[i.codigo,i.categoria,i.talla].join(' ')})), o=>{
        $('aviso').textContent='Agregado al pedido · '+o.name;
        add(o.item,1);
        $('variante-search').blur();
    });

    function changeCenter(center) {
        $('centro').value=center?.id || '';
        const ids=window.eppMatrices[center?.id];
        available=!center?[]:ids?window.eppCatalog.filter(i=>ids.includes(i.id)):window.eppCatalog;
        const ref = window.eppSuggestions[center?.id];
        suggestions = ref ? available.filter(item=>ref.includes(item.id)) : [];
        $('scope').hidden = !suggestions.length;
        $('picker-variante').hidden = !available.length;
        $('pick-center').hidden = !!center;
        $('alcance').textContent = !center ? '' : ids
            ? (available.length ? 'Lista publicada por Bodega para '+center.name+'.' : 'La lista publicada no tiene artículos activos. Contacta a Bodega.')
            : suggestions.length ? 'Sugerencias para '+center.name+'. Puedes elegir otros artículos hasta que Bodega publique la lista.'
            : 'Este centro aún no tiene una lista publicada. Se muestra el catálogo general de Bodega.';
        $('suggested').textContent = 'Sugeridos ('+suggestions.length+')';
        setScope(suggestions.length>0);
        update();
    }

    function setScope(onlySuggested) {
        shown = onlySuggested ? suggestions : available;
        $('suggested').setAttribute('aria-pressed',String(onlySuggested));
        $('all').setAttribute('aria-pressed',String(!onlySuggested));
        $('aviso').textContent='';
        for(const key of ['categoria','talla']) {
            const values=[...new Set(shown.map(i=>i[key]).filter(Boolean))].sort((a,b)=>a.localeCompare(b,'es',{numeric:true}));
            $(key).replaceChildren($(key).options[0],...values.map(v=>new Option(v,v)));
            $(key).value='';
        }
        refreshArticles();
    }
    $('suggested').onclick=()=>setScope(true);
    $('all').onclick=()=>setScope(false);

    document.querySelectorAll('.order-progress').forEach(panel => {
        const steps = panel.querySelector('.order-steps');
        const nav = panel.querySelector('.step-nav');
        const [previous, next] = nav.children;
        function sync() {
            nav.hidden = steps.scrollWidth <= steps.clientWidth + 1;
            previous.disabled = steps.scrollLeft <= 1;
            next.disabled = steps.scrollLeft + steps.clientWidth >= steps.scrollWidth - 1;
        }
        previous.onclick = () => steps.scrollBy(-steps.firstElementChild.offsetWidth, 0);
        next.onclick = () => steps.scrollBy(steps.firstElementChild.offsetWidth, 0);
        steps.addEventListener('scroll', sync);
        panel.closest('details').addEventListener('toggle', sync);
        window.addEventListener('resize', sync);
        sync();
    });

    const initial = centers.find(c=>String(c.id)===$('centro').value);
    window.eppPicker('centro',()=>centers,changeCenter,initial);
    $('insumos').oninput=update;
    Object.entries(window.eppOld||{}).forEach(([id,q])=>add(window.eppCatalog.find(i=>String(i.id)===id),q));
    changeCenter(initial);
})();
