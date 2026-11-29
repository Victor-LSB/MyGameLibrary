// feed-live.js - avisa quando chegam atividades novas no feed, sem recarregar a página.
//
// A cada 30 s (só com a aba visível) pergunta ao servidor qual é o id da atividade mais
// recente do feed. Se for maior que o da página aberta, mostra o botão "Novas atividades";
// ao clicar, busca o feed de novo e troca só o conteúdo. Ao voltar para a aba (ou pelo
// botão Voltar do navegador) a checagem roda na hora, e nesse caso o feed já se atualiza sozinho.

(function () {
    'use strict';

    const INTERVAL = 30000;
    let main = document.getElementById('feedMain');
    if (!main) return;

    let known = parseInt(main.dataset.latestId, 10) || 0;
    let timer = null;
    let busy = false;

    function button() {
        return document.getElementById('feedNewBtn');
    }

    async function fetchLatest() {
        const response = await fetch('index.php?action=feed_latest&since=' + encodeURIComponent(known), {
            cache: 'no-store',
            credentials: 'same-origin',
            headers: { 'Accept': 'application/json' },
        });
        if (!response.ok) throw new Error('HTTP ' + response.status);
        const data = await response.json();
        return data.success ? { latest: parseInt(data.latest, 10) || 0, count: parseInt(data.count, 10) || 0 } : null;
    }

    async function refreshFeed() {
        if (busy) return;
        busy = true;
        const btn = button();
        if (btn) btn.classList.add('is-loading');

        // Lembra o filtro escolhido para aplicar de novo depois da troca
        const pressed = document.querySelector('[data-feed-filter][aria-pressed="true"]');
        const filter = pressed ? pressed.dataset.feedFilter : '';

        try {
            const url = window.location.pathname + window.location.search;
            const response = await fetch(url, { cache: 'no-store', credentials: 'same-origin' });
            if (!response.ok) throw new Error('HTTP ' + response.status);
            const html = await response.text();
            const doc = new DOMParser().parseFromString(html, 'text/html');
            const fresh = doc.getElementById('feedMain');
            if (!fresh) throw new Error('feed não encontrado na resposta');

            main.innerHTML = fresh.innerHTML;
            main.dataset.latestId = fresh.dataset.latestId || '0';
            known = parseInt(main.dataset.latestId, 10) || known;

            if (typeof window.mglFeedInit === 'function') window.mglFeedInit();
            if (filter) {
                const chip = document.querySelector('[data-feed-filter="' + filter + '"]');
                if (chip) chip.click();
            }
            bindButton();
        } catch (error) {
            console.error('Erro ao atualizar o feed:', error);
            // Plano B: recarrega a página inteira
            window.location.reload();
        } finally {
            busy = false;
        }
    }

    async function check(autoApply) {
        if (busy || document.visibilityState !== 'visible') return;
        try {
            const info = await fetchLatest();
            if (info === null || info.latest <= known) return;
            if (autoApply) {
                refreshFeed();
            } else {
                const btn = button();
                const text = document.getElementById('feedNewText');
                if (text) {
                    text.textContent = info.count === 1 ? '1 nova atividade'
                        : info.count > 1 ? info.count + ' novas atividades'
                        : 'Novas atividades';
                }
                if (btn) btn.hidden = false;
            }
        } catch (error) {
            // Sem rede ou sessão expirada: tenta de novo no próximo ciclo
            console.warn('Checagem do feed falhou:', error);
        }
    }

    function bindButton() {
        const btn = button();
        if (!btn || btn.dataset.bound) return;
        btn.dataset.bound = '1';
        btn.addEventListener('click', async () => {
            await refreshFeed();
            main.scrollIntoView({ behavior: 'smooth', block: 'start' });
        });
    }

    function start() {
        stop();
        timer = setInterval(() => check(false), INTERVAL);
    }

    function stop() {
        if (timer) clearInterval(timer);
        timer = null;
    }

    bindButton();
    start();

    // Voltou para a aba: checa na hora e continua o ciclo
    document.addEventListener('visibilitychange', () => {
        if (document.visibilityState === 'visible') {
            check(false);
            start();
        } else {
            stop();
        }
    });

    // Página restaurada pelo botão Voltar (cache do navegador): atualiza sozinho
    window.addEventListener('pageshow', (event) => {
        if (event.persisted) check(true);
    });
})();
