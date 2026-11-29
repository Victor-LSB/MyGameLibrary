// library-filters.js - busca, filtro de status, ordenação, tags e páginas da biblioteca
// sem recarregar a página. Busca a mesma URL que um recarregamento buscaria, troca só a
// contagem, as tags e a lista de jogos, e atualiza o endereço (Voltar/Avançar funcionam).
// Os botões dos cards continuam funcionando porque o status.js usa delegação de eventos.

(function () {
    'use strict';

    const results = document.getElementById('libResults');
    if (!results) return;

    const searchForm = document.getElementById('searchForm');
    const searchInput = document.getElementById('searchInput');
    const statusSelect = document.getElementById('libraryStatus');
    const sortSelect = document.getElementById('librarySort');
    const SWAP_IDS = ['libCount', 'libTags', 'libResults'];

    let controller = null;
    let syncing = false;

    function currentParams() {
        return new URLSearchParams(window.location.search);
    }

    function urlFor(params) {
        const query = params.toString();
        return window.location.pathname + (query ? '?' + query : '');
    }

    function setParam(params, key, value) {
        if (value) params.set(key, value); else params.delete(key);
    }

    // Deixa os campos do filtro iguais ao endereço (usado no Voltar/Avançar)
    function syncControls(params) {
        syncing = true;
        if (searchInput && document.activeElement !== searchInput) {
            searchInput.value = params.get('search') || '';
        }
        [[statusSelect, params.get('filter_status') || ''], [sortSelect, params.get('sort') || 'recent']].forEach(([sel, value]) => {
            if (sel && sel.value !== value) {
                sel.value = value;
                sel.dispatchEvent(new Event('change')); // o customSelect redesenha o rótulo
            }
        });
        syncing = false;
    }

    async function load(params, push) {
        const url = urlFor(params);
        if (controller) controller.abort();
        controller = new AbortController();
        results.classList.add('is-loading');

        try {
            const response = await fetch(url, { signal: controller.signal, credentials: 'same-origin', cache: 'no-store' });
            if (!response.ok) throw new Error('HTTP ' + response.status);
            const doc = new DOMParser().parseFromString(await response.text(), 'text/html');

            SWAP_IDS.forEach((id) => {
                const fresh = doc.getElementById(id);
                const current = document.getElementById(id);
                if (fresh && current) current.innerHTML = fresh.innerHTML;
            });

            if (push) history.pushState({ library: true }, '', url);
        } catch (error) {
            if (error.name === 'AbortError') return;
            console.error('Erro ao filtrar a biblioteca:', error);
            window.location.href = url; // plano B: navegação normal
        } finally {
            results.classList.remove('is-loading');
        }
    }

    function applyFilter(changes, keepPage) {
        const params = currentParams();
        Object.entries(changes).forEach(([key, value]) => setParam(params, key, value));
        if (!keepPage) params.delete('page');
        load(params, true);
    }

    // Busca: espera a pessoa parar de digitar
    if (searchInput) {
        let timer = null;
        searchInput.addEventListener('input', () => {
            clearTimeout(timer);
            timer = setTimeout(() => applyFilter({ search: searchInput.value.trim() }), 350);
        });
    }
    if (searchForm) {
        searchForm.addEventListener('submit', (event) => {
            event.preventDefault();
            applyFilter({ search: searchInput ? searchInput.value.trim() : '' });
        });
    }

    if (statusSelect) {
        statusSelect.addEventListener('change', () => {
            if (!syncing) applyFilter({ filter_status: statusSelect.value });
        });
    }
    if (sortSelect) {
        sortSelect.addEventListener('change', () => {
            if (!syncing) applyFilter({ sort: sortSelect.value === 'recent' ? '' : sortSelect.value });
        });
    }

    // Links de tag, "Limpar" e páginas: mesma página da biblioteca, só que sem recarregar
    document.addEventListener('click', (event) => {
        const link = event.target.closest('#libTags a[href], #libResults a[href]');
        if (!link || event.defaultPrevented || event.button !== 0 || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) return;

        const target = new URL(link.href, window.location.href);
        // Só links para a própria biblioteca: /biblioteca?... (URL amigável) ou index.php?action=home
        const isLibrary = target.pathname === window.location.pathname
            ? (target.searchParams.get('action') || 'home') === 'home'
            : target.searchParams.get('action') === 'home';
        if (target.origin !== window.location.origin || !isLibrary) return;

        event.preventDefault();
        const params = new URLSearchParams(target.search);
        // Mantém o formato do endereço atual (ex.: /biblioteca sem "action")
        if (!currentParams().has('action')) params.delete('action');
        else params.set('action', 'home');
        load(params, true);
        if (target.searchParams.has('page')) {
            results.scrollIntoView({ behavior: 'smooth', block: 'start' });
        }
    });

    window.addEventListener('popstate', () => {
        const params = currentParams();
        syncControls(params);
        load(params, false);
    });
})();
