// Resolve the same Shiki and HTML renderer as the installed spatie/shiki-php.
const { createRequire } = require('node:module');
const { pathToFileURL } = require('node:url');
const fs = require('node:fs');
const local = createRequire(process.cwd() + '/shiki.js');

async function highlight() {
    const [theme, blocks] = JSON.parse(fs.readFileSync(0, 'utf8'));
    const { renderToHtml } = local('./renderer');
    const shiki = await import(pathToFileURL(local.resolve('shiki')).href);
    const results = {};

    if (fs.existsSync(theme) || !Object.hasOwn(shiki.bundledThemes, theme)) return results;

    const highlighter = await shiki.createHighlighter({ themes: [theme], langs: ['html'] });
    for (const [id, [lang, code]] of Object.entries(blocks)) {
        if (!Object.hasOwn(shiki.bundledLanguages, lang)) continue;

        try {
            await highlighter.loadLanguage(lang);
            const { tokens } = highlighter.codeToTokens(code, { lang, theme });
            results[id] = renderToHtml(tokens, { theme: highlighter.setTheme(theme) });
        } catch {
            // The PHP caller retries this block through the original renderer.
        }
    }

    return results;
}

highlight().then(results => process.stdout.write(JSON.stringify(results)))
    .catch(() => { process.exitCode = 1; });
