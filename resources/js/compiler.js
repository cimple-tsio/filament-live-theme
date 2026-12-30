/**
 * The JavaScript twin of `Theme::toCss()`, used for the live preview.
 * `CompilerParityTest` makes sure both produce exactly the same CSS.
 */
;(() => {
    const MODES = { shared: '', light: ':where(html:not(.dark)) ', dark: ':where(html.dark) ' }

    const isValid = (property, value) => {
        if (property.type === 'color') return typeof value === 'string' && /^#(?:[0-9a-f]{6}|[0-9a-f]{8})$/i.test(value)
        if (property.type === 'number') return typeof value === 'number' && value >= property.min && value <= property.max
        return typeof value === 'string' && Object.hasOwn(property.values, value)
    }

    /** CSS that loads a file can send data from the page to another server, so nothing that loads is allowed. */
    const isSafeCss = (css) => {
        // CSS reads "\75 rl(" as "url(", so look at the text the way a browser does.
        const plain = css.replace(/\\(?:([0-9a-f]{1,6})(?:\r\n|[ \t\r\n\f])?|([^\r\n\f]))/gi, (match, code, character) =>
            character ?? (parseInt(code, 16) < 128 ? String.fromCharCode(parseInt(code, 16)) : '?'))
        return !/(?:url|src|image|image-set)\(|@import/i.test(plain)
    }

    const eachValue = (schema, theme, callback) => {
        for (const [id, component] of Object.entries(schema.components)) {
            for (const state of schema.states) {
                if (!component.selectors[state]) continue
                for (const mode of Object.keys(MODES)) {
                    for (const [propertyId, property] of Object.entries(component.properties)) {
                        if ((mode === 'shared') !== Boolean(property.shared)) continue
                        if (state !== 'base' && !component.stateProperties.includes(propertyId)) continue
                        const value = theme.styles?.[id]?.[state]?.[mode]?.[propertyId]
                        if (isValid(property, value)) callback({ id, component, state, mode, propertyId, property, value })
                    }
                }
            }
        }
    }

    const rulesFor = ({ id, component, state, mode, property, value }, mapSelector = (selector) => selector) => {
        const output = property.values ? property.values[value] : `${value}${property.unit ?? ''}`
        return Object.entries(property.rules)
            .filter(([key]) => state === 'base' || !key.includes(':hover'))
            .map(([key, declarations]) => {
                const selector = mapSelector(key.replaceAll('&', () => component.selectors[state]))
                const body = Object.entries(declarations)
                    .map(([name, template]) => `${name}:${template};`.replaceAll('{id}', () => id).replaceAll('{value}', () => output))
                    .join('')
                return `${MODES[mode]}${selector}{${body}}\n`
            })
            .join('')
    }

    /** Drop everything the schema does not know, so imported files cannot carry surprises. */
    const clean = (schema, theme) => {
        const styles = {}
        eachValue(schema, theme ?? {}, ({ id, state, mode, propertyId, value }) => {
            ;(((styles[id] ??= {})[state] ??= {})[mode] ??= {})[propertyId] = value
        })
        return { styles, customCss: typeof theme?.customCss === 'string' ? theme.customCss : '' }
    }

    /** `held` shows one component's hover look without the pointer being on it. */
    const compile = (schema, theme, held = null) => {
        let css = ''
        let heldCss = ''
        eachValue(schema, theme, (entry) => {
            css += rulesFor(entry)
            if (held && entry.id === held.id && entry.state === held.state) {
                heldCss += rulesFor(entry, (selector) => selector.replaceAll(':hover', ''))
            }
        })
        const customCss = theme.customCss ?? ''
        return css + heldCss + (isSafeCss(customCss) ? customCss.replaceAll('</', '<\\/') : '')
    }

    const fontsUrl = (schema, theme) => {
        const slugs = new Set()
        eachValue(schema, theme, ({ property, value }) => {
            if (property.type === 'font' && schema.fonts[value]) slugs.add(`${schema.fonts[value]}:400,500,600,700`)
        })
        return slugs.size ? `https://fonts.bunny.net/css?family=${[...slugs].join('|')}&display=swap` : null
    }

    globalThis.LiveThemeCompiler = { clean, compile, fontsUrl, isSafeCss }
})()
