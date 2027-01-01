(() => {
    try {
        const saved = JSON.parse(
            localStorage.getItem('xlite-offline-page') || 'null',
        );
        const context = JSON.parse(
            localStorage.getItem('xlite-offline-context') || 'null',
        );
        if (
            !saved ||
            !context ||
            saved.page.props.auth.user.id !== context.user.id ||
            !saved.scripts.length
        )
            throw new Error('Offline page not prepared');
        document.documentElement.dataset.offlineShell = 'true';
        history.replaceState(null, '', '/expenses');
        const page = document.createElement('script');
        page.type = 'application/json';
        page.dataset.page = 'app';
        page.textContent = JSON.stringify(saved.page);
        document.head.append(page);
        for (const href of saved.styles) {
            const link = document.createElement('link');
            link.rel = 'stylesheet';
            link.href = href;
            document.head.append(link);
        }
        for (const src of saved.scripts) {
            const script = document.createElement('script');
            script.type = 'module';
            script.src = src;
            document.head.append(script);
        }
    } catch {
        document.getElementById('offline-unavailable').hidden = false;
    }
})();
