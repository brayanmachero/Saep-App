(() => {
    const $ = id => document.getElementById(id);
    const label = item => [item.nombre, item.talla?.trim()].filter(Boolean).join(' · ');
    const centers = window.eppCenters.map(c => ({
        id: c.id, name: [c.codigo_origen, c.nombre].filter(Boolean).join(' · ')
    }));
    let available = [];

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

    const closeArticle = window.eppPicker('variante',()=>available.filter(i=>
        (!$('categoria').value || $('categoria').value===i.categoria) &&
        (!$('talla').value || $('talla').value===i.talla)
    ).map(i=>({item:i,name:label(i),keywords:[i.codigo,i.categoria].join(' ')})), o=>{
        $('aviso').textContent='Agregado al pedido · '+o.name;
        add(o.item,1);
        $('categoria').value='';
        $('talla').value='';
        $('variante-search').blur();
    });

    function changeCenter(center) {
        $('centro').value=center?.id || '';
        const ids=window.eppMatrices[center?.id];
        available=!center?[]:ids?window.eppCatalog.filter(i=>ids.includes(i.id)):window.eppCatalog;
        $('alcance').textContent=!center?'Selecciona un centro para ver sus artículos.':ids?
            (available.length?'Lista de EPP asignados a este centro.':'No hay artículos activos en la lista. Contacta a Bodega.'):'Catálogo general de Bodega.';
        $('variante-search').disabled=!available.length;
        $('aviso').textContent='';
        for(const key of ['categoria','talla']) {
            const values=[...new Set(available.map(i=>i[key]).filter(Boolean))].sort((a,b)=>a.localeCompare(b,'es',{numeric:true}));
            $(key).replaceChildren($(key).options[0],...values.map(v=>new Option(v,v)));
            $(key).value='';
        }
        closeArticle();
        update();
    }

    const initial = centers.find(c=>String(c.id)===$('centro').value);
    window.eppPicker('centro',()=>centers,changeCenter,initial);
    $('insumos').oninput=update;
    Object.entries(window.eppOld||{}).forEach(([id,q])=>add(window.eppCatalog.find(i=>String(i.id)===id),q));
    changeCenter(initial);
})();
