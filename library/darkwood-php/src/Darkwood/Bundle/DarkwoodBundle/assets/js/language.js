const languages = {en: 'English', fr: 'Français', de: 'Deutsch'};
const labels = {en: 'Language', fr: 'Langue', de: 'Sprache'};

export function setupLanguageSelector(host, flagUrl, catalog = {}) {
    const url = new URL(location.href);
    const requested = url.searchParams.get('lang');
    let language = Object.hasOwn(languages, requested) ? requested : 'en';
    try {
        if (Object.hasOwn(languages, requested)) {
            localStorage.setItem('darkwood_language', requested);
        } else {
            const saved = localStorage.getItem('darkwood_language');
            if (Object.hasOwn(languages, saved)) language = saved;
        }
    } catch {}
    document.documentElement.lang = language;

    for (const element of document.querySelectorAll('[data-dw-text]')) {
        const text = catalog[language]?.[element.dataset.dwText] ?? catalog.en?.[element.dataset.dwText];
        if (text) element.textContent = text;
    }
    for (const attribute of ['aria-label', 'placeholder']) {
        for (const element of document.querySelectorAll(`[data-dw-${attribute}]`)) {
            const key = element.getAttribute(`data-dw-${attribute}`);
            const text = catalog[language]?.[key] ?? catalog.en?.[key];
            if (text) element.setAttribute(attribute, text);
        }
    }

    const flag = (locale) => Object.assign(document.createElement('img'), {
        src: flagUrl(locale), alt: '', width: 24, height: 16,
    });
    const details = document.createElement('details');
    details.className = 'dw-language-selector';
    const trigger = document.createElement('summary');
    trigger.className = 'dw-header-action dw-header-chevron dw-nav-link';
    trigger.setAttribute('aria-label', `${labels[language]}: ${languages[language]}`);
    trigger.append(flag(language));
    const options = document.createElement('ul');
    options.className = 'dw-language-selector__options';

    for (const [locale, name] of Object.entries(languages)) {
        const row = document.createElement('li');
        const option = document.createElement(locale === language ? 'span' : 'a');
        option.lang = locale;
        if (locale === language) {
            option.setAttribute('aria-current', 'true');
        } else {
            const target = new URL(url);
            target.searchParams.set('lang', locale);
            option.href = target.href;
            option.hreflang = locale;
        }
        option.append(flag(locale), name);
        row.append(option);
        options.append(row);
    }
    details.append(trigger, options);
    host.replaceChildren(details);
    details.addEventListener('keydown', (event) => {
        if (event.key === 'Escape' && details.open) {
            details.open = false;
            trigger.focus();
        }
    });

    return (key) => catalog[language]?.[key] ?? catalog.en?.[key] ?? '';
}

for (const host of document.querySelectorAll('[data-dw-language-flags]')) {
    const catalogUrl = host.dataset.dwLanguageCatalog;
    const catalog = catalogUrl ? await fetch(catalogUrl).then((response) => response.ok ? response.json() : {}).catch(() => ({})) : {};
    setupLanguageSelector(host, (locale) => `${host.dataset.dwLanguageFlags}${locale}.png`, catalog);
}
