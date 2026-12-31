// Starts the modules a page asks for with data-module. Pages without one load nothing else.

// Passes the version on, so that browsers reload the modules after an update as well.
const version = new URL(import.meta.url).search;

const modules = {
    'auto-refresh': () => import(`./modules/auto-refresh.js${version}`),
    captcha: () => import(`./modules/captcha.js${version}`),
    repetition: () => import(`./modules/repetition.js${version}`),
    'response-chart': () => import(`./modules/response-chart.js${version}`),
};

for (const element of document.querySelectorAll('[data-module]')) {
    modules[element.dataset.module]?.().then((module) => module.init(element));
}
