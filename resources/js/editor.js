;(() => {
    if (customElements.get('live-theme-editor')) return

    const { clean, compile, fontsUrl, isSafeCss } = globalThis.LiveThemeCompiler
    const HISTORY_LIMIT = 60
    const PANEL_WIDTH = 328

    const h = (tag, props = {}, ...children) => {
        const element = document.createElement(tag)
        for (const [name, value] of Object.entries(props)) {
            if (value === undefined || value === null || value === false) continue
            if (name.startsWith('on')) element.addEventListener(name.slice(2), value)
            else if (name === 'value') element.value = value
            else if (name === 'style') element.style.cssText = value
            else element.setAttribute(name, value === true ? '' : value)
        }
        element.append(...children.flat(Infinity).filter((child) => child !== null && child !== undefined && child !== false))
        return element
    }

    const icon = (path) => {
        const span = h('span', { class: 'icon', 'aria-hidden': 'true' })
        span.innerHTML = `<svg viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round">${path}</svg>`
        return span
    }

    const ICONS = {
        brush: '<path d="M16.5 3.5c-3 1-6.5 4-8 7l2 2c3-1.500 6-5 7-8z"/><path d="M8 11.500c-2 0-3 1.500-3 3 0 1-.8 1.800-2 2 3 1 7 .3 7-3"/>',
        pick: '<path d="M4 3l5 13 2-5.500L16.500 8.500z"/>',
        hand: '<rect x="3" y="4" width="14" height="12" rx="2"/><path d="M3 8h14"/>',
        undo: '<path d="M7 4L3.500 7.500 7 11"/><path d="M4 7.500h8a4 4 0 010 8H9"/>',
        redo: '<path d="M13 4l3.500 3.500L13 11"/><path d="M16 7.500H8a4 4 0 000 8h3"/>',
        sun: '<circle cx="10" cy="10" r="3"/><path d="M10 3v1.500M10 15.500V17M3 10h1.500M15.500 10H17M5 5l1 1M14 14l1 1M5 15l1-1M14 6l1-1"/>',
        moon: '<path d="M16 11.500A6.500 6.500 0 118.500 4 5.200 5.200 0 0016 11.500z"/>',
        close: '<path d="M5 5l10 10M15 5L5 15"/>',
    }

    const canvas = document.createElement('canvas')
    canvas.width = canvas.height = 1
    const context = canvas.getContext('2d', { willReadFrequently: true })

    /** Any CSS colour, including oklch(), as hex. Null when it is fully transparent or unreadable. */
    const toHex = (color) => {
        if (!color || !CSS.supports('color', color)) return null
        context.clearRect(0, 0, 1, 1)
        context.fillStyle = color
        context.fillRect(0, 0, 1, 1)
        const [red, green, blue, alpha] = context.getImageData(0, 0, 1, 1).data
        if (alpha === 0) return null
        const parts = alpha === 255 ? [red, green, blue] : [red, green, blue, alpha]
        return '#' + parts.map((part) => part.toString(16).padStart(2, '0')).join('')
    }

    const isVisible = (element) => {
        const box = element.getBoundingClientRect()
        return box.width > 0 && box.height > 0
    }

    class LiveThemeEditor extends HTMLElement {
        connectedCallback() {
            this.config = JSON.parse(document.getElementById('live-theme-config').textContent)
            this.schema = this.config.schema
            this.published = clean(this.schema, this.config.published)
            this.controller = new AbortController()
            this.restoreSession()

            this.root = this.shadowRoot ?? this.attachShadow({ mode: 'open' })
            const sheet = new CSSStyleSheet()
            sheet.replaceSync(STYLES)
            this.root.adoptedStyleSheets = [sheet]

            this.listen()
            this.applyTheme()
            this.render()
        }

        disconnectedCallback() {
            this.controller.abort()
            cancelAnimationFrame(this.frame)
        }

        // Session: the draft lives in this browser tab, so it survives moving between pages.

        get storageKey() {
            return `live-theme:${this.config.panel}`
        }

        restoreSession() {
            let saved = {}
            try {
                saved = JSON.parse(sessionStorage.getItem(this.storageKey)) ?? {}
            } catch {}

            this.isOpen = saved.isOpen ?? false
            this.isPicking = saved.isPicking ?? true
            this.tab = saved.tab ?? 'style'
            this.componentId = this.schema.components[saved.componentId] ? saved.componentId : 'global'
            this.state = 'base'
            this.past = saved.past ?? []
            this.future = saved.future ?? []
            this.theme = saved.theme ? clean(this.schema, saved.theme) : structuredClone(this.published)
            this.trail = []
        }

        saveSession() {
            const { isOpen, isPicking, tab, componentId, past, future } = this
            const theme = this.isDirty ? this.theme : null
            try {
                sessionStorage.setItem(this.storageKey, JSON.stringify({ isOpen, isPicking, tab, componentId, past, future, theme }))
            } catch {}
        }

        get isDirty() {
            return JSON.stringify(clean(this.schema, this.theme)) !== JSON.stringify(this.published)
        }

        get mode() {
            return document.documentElement.classList.contains('dark') ? 'dark' : 'light'
        }

        // Changing the theme

        /** Remember the theme as it was, so the change that follows can be undone. */
        remember() {
            this.past.push(JSON.stringify(this.theme))
            if (this.past.length > HISTORY_LIMIT) this.past.shift()
            this.future = []
            this.message = null
        }

        replaceTheme(theme) {
            this.remember()
            this.theme = clean(this.schema, theme)
            this.commit()
        }

        travel(from, to) {
            if (!from.length) return
            to.push(JSON.stringify(this.theme))
            this.message = null
            this.theme = clean(this.schema, JSON.parse(from.pop()))
            this.commit()
        }

        commit() {
            this.applyTheme()
            this.saveSession()
            this.render()
        }

        bucketFor(property) {
            return property.shared ? 'shared' : this.mode
        }

        getValue(propertyId, property) {
            return this.theme.styles[this.componentId]?.[this.state]?.[this.bucketFor(property)]?.[propertyId]
        }

        setValue(propertyId, property, value) {
            const states = (this.theme.styles[this.componentId] ??= {})
            const modes = (states[this.state] ??= {})
            const values = (modes[this.bucketFor(property)] ??= {})
            if (value === undefined) delete values[propertyId]
            else values[propertyId] = value
        }

        applyTheme() {
            const held = this.isOpen && this.state === 'hover' ? { id: this.componentId, state: 'hover' } : null
            for (const stale of document.querySelectorAll('[data-live-theme]')) stale.remove()

            const url = fontsUrl(this.schema, this.theme)
            this.fontLink ??= h('link', { rel: 'stylesheet', 'data-live-theme-preview': true })
            if (url && this.fontLink.getAttribute('href') !== url) this.fontLink.href = url
            this.styleElement ??= h('style', { 'data-live-theme-preview': true })
            this.styleElement.textContent = compile(this.schema, this.theme, held)

            for (const other of document.querySelectorAll('[data-live-theme-preview]')) {
                if (other !== this.styleElement && other !== this.fontLink) other.remove()
            }
            if (url && !this.fontLink.isConnected) document.head.append(this.fontLink)
            if (!url) this.fontLink.remove()
            if (!this.styleElement.isConnected) document.head.append(this.styleElement)
        }

        // Picking things on the page

        listen() {
            const { signal } = this.controller
            const isOwn = (event) => event.composedPath().includes(this)
            const isBlocking = (event) => this.isOpen && this.isPicking && !isOwn(event)

            for (const type of ['pointerdown', 'mousedown', 'pointerup', 'mouseup', 'touchstart', 'click', 'dblclick', 'submit']) {
                document.addEventListener(type, (event) => {
                    if (!isBlocking(event)) return
                    event.preventDefault()
                    event.stopImmediatePropagation()
                    if (type === 'click') this.pick(event.target)
                }, { capture: true, passive: false, signal })
                // Open dropdowns close on outside clicks. Keep them open while using the editor.
                this.addEventListener(type, (event) => event.stopPropagation(), { signal })
            }

            // Pressing a button first ends typing in a field, which redraws the panel. Wait for the click, or it would land on a button that is gone.
            this.addEventListener('mousedown', (event) => {
                this.isPressing = event.button === 0 && Boolean(event.composedPath()[0].closest?.('button'))
            }, { capture: true, signal })
            window.addEventListener('mouseup', () => {
                this.isPressing = false
                if (this.isStale) setTimeout(() => this.isStale && this.render())
            }, { capture: true, signal })

            // An open modal traps focus from a listener on the document. Getting there first, on the window, lets the editor keep it.
            window.addEventListener('focusin', (event) => {
                if (isOwn(event)) event.stopImmediatePropagation()
            }, { capture: true, signal })

            document.addEventListener('pointermove', (event) => {
                this.hovered = isBlocking(event) ? (this.trailFor(event.target)[0] ?? null) : null
                // A part is under the pointer when picked, so its normal look can only be read after leaving it.
                if (!this.isPickHovered || this.selected?.matches(':hover')) return
                this.isPickHovered = false
                this.render()
            }, { signal })

            document.addEventListener('keydown', (event) => {
                if (!this.isOpen) return
                const isTyping = event.composedPath()[0]?.matches?.('input:not([type=range], [type=color]), textarea, select, [contenteditable]')
                if (event.key === 'Escape' && this.isPicking && !isOwn(event)) this.setPicking(false)
                if (isTyping || !(event.metaKey || event.ctrlKey) || event.key.toLowerCase() !== 'z') return
                event.preventDefault()
                event.shiftKey ? this.travel(this.future, this.past) : this.travel(this.past, this.future)
            }, { signal })

            // Filament's own theme switcher can change the mode too.
            let mode = this.mode
            const observer = new MutationObserver(() => {
                if (mode === this.mode) return
                mode = this.mode
                this.render()
            })
            observer.observe(document.documentElement, { attributes: true, attributeFilter: ['class'] })
            signal.addEventListener('abort', () => observer.disconnect())

            const track = () => {
                this.positionOutlines()
                this.frame = requestAnimationFrame(track)
            }
            track()
        }

        /** Every stylable part around an element, from the inside out. */
        trailFor(element) {
            return Object.entries(this.schema.components)
                .map(([id, component], order) => {
                    const match = element.closest?.(component.selectors.base)
                    if (!match) return null
                    let depth = 0
                    for (let node = match; node; node = node.parentElement) depth++
                    return { id, element: match, depth, order }
                })
                .filter(Boolean)
                .sort((a, b) => b.depth - a.depth || b.order - a.order)
        }

        pick(element) {
            this.trail = this.trailFor(element)
            if (!this.trail.length) return
            this.isPickHovered = true
            this.select(this.trail[0].id, this.trail[0].element)
        }

        select(componentId, element = null) {
            this.componentId = componentId
            this.selected = element
            this.state = 'base'
            this.tab = 'style'
            this.commit()
        }

        findElement() {
            if (this.selected?.isConnected) return this.selected
            const matches = [...document.querySelectorAll(this.schema.components[this.componentId].selectors.base)]
            return (this.selected = matches.find(isVisible) ?? matches[0] ?? null)
        }

        setPicking(isPicking) {
            this.isPicking = isPicking
            this.hovered = null
            this.saveSession()
            this.render()
        }

        positionOutlines() {
            if (!this.isOpen || !this.outlines) return
            const place = (outline, element, label) => {
                const isShown = this.isPicking && element?.isConnected && isVisible(element) && element !== document.documentElement
                outline.hidden = !isShown
                if (!isShown) return
                const box = element.getBoundingClientRect()
                outline.style.cssText = `translate:${box.left}px ${box.top}px;width:${box.width}px;height:${box.height}px`
                outline.classList.toggle('inside', box.top < 24)
                outline.firstChild.textContent = label
            }
            const components = this.schema.components
            const isSame = this.hovered?.element === this.selected
            place(this.outlines.selected, this.selected, components[this.componentId].label)
            place(this.outlines.hovered, isSame ? null : this.hovered?.element, components[this.hovered?.id]?.label)
        }

        // Saving and sharing

        async publish() {
            const sent = JSON.stringify(clean(this.schema, this.theme))
            this.isPublishing = true
            this.message = null
            this.render()
            try {
                const response = await fetch(this.config.publishUrl, {
                    method: 'PUT',
                    headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': this.config.csrfToken },
                    body: `{"theme":${sent}}`,
                })
                if (!response.ok) {
                    throw new Error({
                        403: 'You are not allowed to change this theme.',
                        419: 'Your session expired. Reload the page and publish again. Your draft is kept.',
                        422: 'The theme was rejected. Custom CSS cannot use url() or @import, or be very long.',
                    }[response.status] ?? 'Publishing failed. Your draft is kept, so you can try again.')
                }
                this.published = clean(this.schema, (await response.json()).theme)
                // Changes made while waiting are not published yet, so they stay as a draft.
                const isUnchanged = JSON.stringify(clean(this.schema, this.theme)) === sent
                if (isUnchanged) this.theme = structuredClone(this.published)
                this.message = { text: isUnchanged ? 'Published. Everyone sees this theme now.' : 'Published, except for your latest changes.' }
            } catch (error) {
                this.message = { text: error instanceof TypeError ? 'No connection. Your draft is kept.' : error.message, isError: true }
            }
            this.isPublishing = false
            this.commit()
            // The page's own config is stale now, and Livewire may show this page again from its cache.
            this.config.published = this.published
            document.getElementById('live-theme-config').textContent = JSON.stringify(this.config)
        }

        exportTheme() {
            const url = URL.createObjectURL(new Blob([JSON.stringify(clean(this.schema, this.theme), null, 4)], { type: 'application/json' }))
            h('a', { href: url, download: `${this.config.panel}-theme.json` }).click()
            setTimeout(() => URL.revokeObjectURL(url), 1000)
        }

        async importTheme(file) {
            try {
                const theme = JSON.parse(await file.text())
                if (typeof theme?.styles !== 'object') throw new Error()
                // Theme files come from other people, so say what they bring along.
                const customCss = typeof theme.customCss === 'string' && this.config.allowsCustomCss ? theme.customCss : ''
                const isSafe = isSafeCss(customCss)
                this.replaceTheme({ ...theme, customCss: isSafe ? customCss : '' })
                this.message = !isSafe
                    ? { text: 'Theme imported without its custom CSS, because that tries to load files from elsewhere.', isError: true }
                    : { text: customCss.trim() ? 'Theme imported. It has custom CSS: check the CSS tab before you publish.' : 'Theme imported. Publish it to make it live.' }
                this.updateFooter()
            } catch {
                this.message = { text: 'That file is not a theme exported from here.', isError: true }
                this.render()
            }
        }

        // Interface

        setOpen(isOpen) {
            this.isOpen = isOpen
            this.message = null
            this.state = 'base'
            this.commit()
        }

        render() {
            this.isStale = this.isPressing
            if (this.isStale) return
            document.body.style.marginInlineEnd = this.isOpen && innerWidth >= 1024 ? `${PANEL_WIDTH}px` : ''
            this.renderLoginPreview()

            if (!this.isOpen) {
                this.outlines = null
                this.root.replaceChildren(
                    h('button', { class: 'launcher', type: 'button', onclick: () => this.setOpen(true) },
                        icon(ICONS.brush), this.isDirty ? 'Unpublished theme' : 'Customize', this.isDirty && h('i', { class: 'dot' })),
                )
                return
            }

            const scrollTop = this.root.querySelector('.body')?.scrollTop ?? 0
            const focused = this.root.activeElement?.dataset.key
            this.findElement()
            this.outlines = {
                hovered: h('div', { class: 'outline hovered', hidden: true }, h('span')),
                selected: h('div', { class: 'outline', hidden: true }, h('span')),
            }

            this.root.replaceChildren(
                this.outlines.hovered,
                this.outlines.selected,
                h('aside', { class: 'panel', 'aria-label': 'Theme editor' },
                    this.renderHeader(),
                    h('nav', { class: 'tabs' }, [['style', 'Style'], ['themes', 'Themes'], this.config.allowsCustomCss && ['css', 'CSS']].filter(Boolean).map(([id, label]) =>
                        h('button', { type: 'button', 'aria-pressed': String(this.tab === id), onclick: () => { this.tab = id; this.saveSession(); this.render() } }, label))),
                    h('div', { class: 'body' }, { style: () => this.renderStyleTab(), themes: () => this.renderThemesTab(), css: () => this.renderCssTab() }[this.tab]()),
                    this.renderFooter(),
                ),
            )
            this.root.querySelector('.body').scrollTop = scrollTop
            if (focused) this.root.querySelector(`[data-key="${focused}"]`)?.focus({ preventScroll: true })
        }

        renderHeader() {
            const tool = (label, path, onclick, options = {}) =>
                h('button', { type: 'button', class: 'tool', title: label, 'aria-label': label, onclick, ...options }, icon(path))

            return h('header', {},
                h('div', { class: 'segment' },
                    h('button', { type: 'button', title: 'Click things on the page to style them', 'aria-pressed': String(this.isPicking), onclick: () => this.setPicking(true) }, icon(ICONS.pick), 'Select'),
                    h('button', { type: 'button', title: 'Use the page normally (Esc)', 'aria-pressed': String(!this.isPicking), onclick: () => this.setPicking(false) }, icon(ICONS.hand), 'Browse')),
                h('div', { class: 'tools' },
                    tool('Undo', ICONS.undo, () => this.travel(this.past, this.future), { disabled: !this.past.length }),
                    tool('Redo', ICONS.redo, () => this.travel(this.future, this.past), { disabled: !this.future.length }),
                    this.config.hasDarkMode && tool(this.mode === 'dark' ? 'Style light mode' : 'Style dark mode', this.mode === 'dark' ? ICONS.sun : ICONS.moon, () => document.documentElement.classList.toggle('dark')),
                    tool('Close editor', ICONS.close, () => this.setOpen(false))),
            )
        }

        renderStyleTab() {
            const component = this.schema.components[this.componentId]
            const groups = {}
            for (const [id, property] of Object.entries(component.properties)) {
                if (this.state !== 'base' && !component.stateProperties.includes(id)) continue
                ;(groups[property.group] ??= []).push([id, property])
            }
            const states = Object.keys(component.selectors)
            const isStyled = Boolean(clean(this.schema, this.theme).styles[this.componentId])

            return [
                h('div', { class: 'target' },
                    h('select', { 'aria-label': 'Part to style', 'data-key': 'component', onchange: (event) => { this.trail = []; this.select(event.target.value) } },
                        Object.entries(this.schema.components).map(([id, { label }]) => h('option', { value: id, selected: id === this.componentId }, label))),
                    this.trail.length > 1 && h('div', { class: 'trail' }, this.trail.map(({ id, element }) =>
                        h('button', { type: 'button', 'aria-pressed': String(id === this.componentId), onclick: () => this.select(id, element) }, this.schema.components[id].label)))),
                states.length > 1 && h('div', { class: 'segment wide' }, states.map((state) =>
                    h('button', { type: 'button', 'aria-pressed': String(this.state === state), onclick: () => { this.state = state; this.applyTheme(); this.render() } },
                        { base: 'Normal', hover: 'Hover', active: 'Active' }[state]))),
                Object.entries(groups).map(([name, properties]) =>
                    h('section', {}, h('h3', {}, name), properties.map(([id, property]) => this.renderControl(id, property)))),
                !this.selected && this.componentId !== 'global' && h('p', { class: 'hint' }, 'There is none on this page. Switch to Browse and open a page that has one to see your changes.'),
                isStyled && h('button', { type: 'button', class: 'link', onclick: () => {
                    const styles = { ...this.theme.styles }
                    delete styles[this.componentId]
                    this.replaceTheme({ ...this.theme, styles })
                } }, `Reset ${component.label.toLowerCase()}`),
            ]
        }

        /** What the page shows right now, so controls start from the real look and not from zero. */
        currentLook(property) {
            const { css, within } = property.read ?? {}
            const element = css && this.findElement()
            const target = within ? element?.querySelector(within) : element
            if (!target) return null
            // Without transitions, or this could read a colour that is still halfway to its new value.
            const transition = target.style.transition
            target.style.transition = 'none'
            const value = getComputedStyle(target).getPropertyValue(css).trim()
            target.style.transition = transition
            if (property.type === 'color') return toHex(value)
            const number = parseFloat(value)
            return Number.isFinite(number) ? Math.min(property.max, Math.max(property.min, Math.round(number / property.step) * property.step)) : null
        }

        renderControl(id, property) {
            const value = this.getValue(id, property)
            const key = `control-${id}`
            let isChanging = false
            const preview = (next) => {
                if (!isChanging) this.remember()
                isChanging = true
                this.setValue(id, property, next)
                this.applyTheme()
            }
            const finish = () => { isChanging = false; this.commit() }
            const set = (next) => { preview(next); finish() }

            let control
            if (property.type === 'color') {
                const shown = value ?? this.currentLook(property)
                const alpha = shown?.length === 9 ? shown.slice(7) : ''
                const swatch = h('input', {
                    type: 'color', value: shown?.slice(0, 7) ?? '#ffffff', 'aria-label': property.label, 'data-key': key,
                    oninput: (event) => {
                        // A see-through colour stays see-through while its hue changes.
                        const next = event.target.value + (value ? alpha : '')
                        text.value = next
                        well.style.setProperty('--color', next)
                        preview(next)
                    },
                    onchange: finish,
                })
                const well = h('span', { class: 'well', style: `--color:${shown ?? 'transparent'}` }, swatch)
                const text = h('input', {
                    type: 'text', class: 'hex', value: value ?? '', placeholder: shown ?? 'none', spellcheck: 'false', maxlength: '9', 'aria-label': `${property.label} as hex`, 'data-key': `${key}-hex`,
                    oninput: (event) => {
                        const typed = event.target.value.trim().toLowerCase()
                        if (!/^#([0-9a-f]{6}|[0-9a-f]{8})$/.test(typed)) return
                        well.style.setProperty('--color', typed)
                        preview(typed)
                        this.updateFooter()
                    },
                    onchange: (event) => {
                        const typed = event.target.value.trim().replace(/^#?/, '#').toLowerCase()
                        const hex = /^#[0-9a-f]{3}$/.test(typed) ? '#' + [...typed.slice(1)].map((digit) => digit + digit).join('') : typed
                        if (hex === '#') set(undefined)
                        else if (/^#([0-9a-f]{6}|[0-9a-f]{8})$/.test(hex)) set(hex)
                        else finish()
                    },
                })
                control = [well, text]
            } else if (property.type === 'number') {
                const { min, max, step, unit } = property
                const shown = value ?? this.currentLook(property) ?? property.default ?? min
                const round = (number) => Number(Number(number).toFixed(3))
                const number = h('input', {
                    type: 'number', min, max, step, value: value ?? '', placeholder: round(shown), 'aria-label': `${property.label} in ${unit}`, 'data-key': `${key}-number`,
                    onchange: (event) => set(event.target.value === '' ? undefined : Math.min(max, Math.max(min, round(event.target.value)))),
                })
                control = [
                    h('input', {
                        type: 'range', min, max, step, value: shown, 'aria-label': property.label, 'data-key': key,
                        oninput: (event) => { number.value = event.target.value; preview(round(event.target.value)) },
                        onchange: finish,
                    }),
                    number,
                    h('small', {}, unit),
                ]
            } else {
                control = h('select', { 'aria-label': property.label, 'data-key': key, onchange: (event) => set(event.target.value || undefined) },
                    h('option', { value: '' }, 'Default'),
                    Object.keys(property.values).map((option) => h('option', { value: option, selected: option === value }, option)))
            }

            return h('div', { class: `row ${property.type}` },
                h('span', { class: 'label' }, property.label),
                h('div', { class: 'control' }, control),
                h('button', { type: 'button', class: 'clear', title: `Reset ${property.label.toLowerCase()}`, 'aria-label': `Reset ${property.label.toLowerCase()}`, disabled: value === undefined, onclick: () => set(undefined) }, icon(ICONS.close)))
        }

        renderThemesTab() {
            const file = h('input', { type: 'file', accept: '.json,application/json', hidden: true, onchange: (event) => event.target.files[0] && this.importTheme(event.target.files[0]) })

            return [
                h('p', { class: 'hint' }, 'A starter theme replaces your current draft. You can undo it.'),
                this.config.presets.map((preset) =>
                    h('button', { type: 'button', class: 'preset', onclick: () => this.replaceTheme({ styles: preset.styles, customCss: this.theme.customCss }) },
                        h('span', { class: 'swatches' }, preset.swatches.map((color) => h('i', { style: `background:${color}` }))),
                        h('strong', {}, preset.name),
                        h('span', {}, preset.description))),
                h('div', { class: 'buttons' },
                    h('button', { type: 'button', onclick: () => this.exportTheme() }, 'Export file'),
                    h('button', { type: 'button', onclick: () => file.click() }, 'Import file'),
                    file),
                h('button', { type: 'button', class: 'link', onclick: () => this.replaceTheme({ styles: {}, customCss: '' }) }, 'Go back to the original Filament look'),
            ]
        }

        renderCssTab() {
            return [
                h('p', { class: 'hint' }, 'Applied after everything else. Useful Filament classes: .fi-sidebar, .fi-btn, .fi-section, .fi-ta-row.'),
                h('textarea', {
                    spellcheck: 'false', 'aria-label': 'Custom CSS', 'data-key': 'custom-css', placeholder: '.fi-header-heading {\n    font-style: italic;\n}', value: this.theme.customCss,
                    onfocus: () => { this.cssIsChanging = false },
                    oninput: (event) => {
                        if (!this.cssIsChanging) this.remember()
                        this.cssIsChanging = true
                        this.theme.customCss = event.target.value
                        this.message = isSafeCss(event.target.value) ? null : { text: 'Custom CSS cannot load files with url() or @import, so it is switched off.', isError: true }
                        this.applyTheme()
                        this.updateFooter()
                    },
                    onchange: () => this.saveSession(),
                }),
            ]
        }

        renderFooter() {
            return h('footer', {},
                this.message && h('p', { class: this.message.isError ? 'message error' : 'message', role: 'status' }, this.message.text),
                h('div', { class: 'buttons' },
                    h('button', { type: 'button', disabled: !this.isDirty || this.isPublishing, onclick: () => this.replaceTheme(this.published) }, 'Discard'),
                    h('button', { type: 'button', class: 'primary', disabled: !this.isDirty || this.isPublishing, onclick: () => this.publish() }, this.isPublishing ? 'Publishing…' : 'Publish')))
        }

        updateFooter() {
            this.root.querySelector('footer')?.replaceWith(this.renderFooter())
        }

        /** Nobody can edit the login page while logged out, so show a stand-in for it. */
        renderLoginPreview() {
            const isNeeded = this.isOpen && this.componentId.startsWith('login-')
            if (!isNeeded) {
                this.loginPreview?.remove()
                this.loginPreview = null
                return
            }
            if (this.loginPreview?.isConnected) return
            const field = (label) => h('div', { style: 'display:grid;gap:8px;margin-top:24px' },
                h('span', { style: 'font-size:14px;font-weight:500' }, label),
                h('div', { class: 'fi-input-wrp' }, h('input', { class: 'fi-input', tabindex: '-1' })))
            this.loginPreview = h('div', { class: 'fi-body', style: `position:fixed;inset:0 ${innerWidth >= 1024 ? PANEL_WIDTH : 0}px 0 0;z-index:60;overflow:auto` },
                h('div', { class: 'fi-simple-layout' }, h('div', { class: 'fi-simple-main-ctn' }, h('div', { class: 'fi-simple-main fi-width-lg' },
                    h('div', { class: 'fi-simple-header' }, h('h1', { class: 'fi-simple-header-heading' }, 'Sign in')),
                    field('Email address'), field('Password'),
                    h('span', { class: 'fi-btn fi-size-md fi-color fi-color-primary', style: '--bg:var(--primary-600);--dark-bg:var(--primary-600);--text:#fff;--dark-text:#fff;width:100%;margin-top:24px' }, 'Sign in')))))
            document.body.append(this.loginPreview)
            this.selected = null
        }
    }

    const STYLES = `
        :host { all: initial; position: relative; z-index: 2147483000; color-scheme: dark; font: 13px/1.4 ui-sans-serif, system-ui, sans-serif;
            --bg: #1d1f21; --raised: #2a2d30; --line: #3a3e42; --text: #eceeef; --muted: #a3a9ae; --mark: #ff6b3d; }
        *, ::before, ::after { box-sizing: border-box; margin: 0; }
        [hidden] { display: none !important; }
        button, input, select, textarea { font: inherit; color: inherit; }
        button { cursor: pointer; border: 0; background: none; border-radius: 6px; }
        button:disabled { opacity: .4; cursor: default; }
        :focus-visible { outline: 2px solid var(--mark); outline-offset: 1px; }
        .icon { display: inline-flex; } .icon svg { width: 16px; height: 16px; }

        .launcher { position: fixed; inset-block-end: 20px; inset-inline-end: 20px; z-index: 2147483000; display: flex; align-items: center; gap: 8px;
            padding: 10px 16px; border-radius: 99px; background: var(--bg); color: var(--text); font-weight: 600; box-shadow: 0 6px 20px rgb(0 0 0 / .3); }
        .launcher:hover { background: var(--raised); }
        .dot { width: 8px; height: 8px; border-radius: 50%; background: var(--mark); }

        .outline { position: fixed; inset: 0 auto auto 0; z-index: 2147482000; pointer-events: none; outline: 2px solid var(--mark); outline-offset: 1px; border-radius: 3px; }
        .outline.hovered { outline-style: dashed; outline-width: 1.5px; }
        .outline span { position: absolute; inset: auto auto calc(100% + 3px) -1px; padding: 1px 6px; border-radius: 3px; background: var(--mark); color: #1d0f08; font-size: 11px; font-weight: 600; white-space: nowrap; }
        .outline.inside span { inset: 3px auto auto 3px; }

        .panel { position: fixed; inset-block: 0; inset-inline-end: 0; z-index: 2147483000; width: ${PANEL_WIDTH}px; max-width: 100vw; display: flex; flex-direction: column;
            background: var(--bg); color: var(--text); border-inline-start: 1px solid var(--line); }
        header { display: flex; justify-content: space-between; align-items: center; padding: 12px; }
        .tools { display: flex; } .tool { padding: 7px; } .tool:not(:disabled):hover { background: var(--raised); }
        .segment { display: flex; padding: 3px; border-radius: 8px; background: var(--raised); }
        .segment button { display: flex; align-items: center; justify-content: center; gap: 5px; padding: 5px 9px; color: var(--muted); }
        .segment button[aria-pressed=true] { background: var(--line); color: var(--text); }
        .segment.wide button { flex: 1; }

        .tabs { display: flex; gap: 18px; padding: 0 16px; border-block-end: 1px solid var(--line); }
        .tabs button { padding: 8px 0 10px; border-radius: 0; color: var(--muted); border-block-end: 2px solid transparent; margin-block-end: -1px; }
        .tabs button[aria-pressed=true] { color: var(--text); border-color: var(--mark); }

        .body { flex: 1; overflow-y: auto; padding: 16px; display: flex; flex-direction: column; gap: 18px; }
        .body > * { flex-shrink: 0; }
        .hint { color: var(--muted); }
        .target { display: grid; gap: 8px; }
        select, input[type=text], input[type=number], textarea { width: 100%; min-width: 0; padding: 5px 8px; border: 1px solid var(--line); border-radius: 6px; background: var(--raised); }
        .target select { padding: 8px; font-size: 14px; font-weight: 600; }
        .trail { display: flex; flex-wrap: wrap; gap: 4px; }
        .trail button { padding: 2px 8px; border: 1px solid var(--line); border-radius: 99px; color: var(--muted); font-size: 12px; }
        .trail button[aria-pressed=true], .trail button:hover { color: var(--text); border-color: var(--muted); }

        section { display: grid; gap: 8px; }
        h3 { font-size: 13px; font-weight: 600; }
        .row { display: grid; grid-template-columns: 92px 1fr 22px; align-items: center; gap: 8px; }
        .label { color: var(--muted); }
        .control { display: flex; align-items: center; gap: 8px; min-width: 0; }
        .clear { padding: 3px; color: var(--muted); } .clear .icon svg { width: 14px; height: 14px; } .clear:disabled { visibility: hidden; } .clear:hover { color: var(--text); }
        .well { position: relative; flex: none; width: 30px; height: 28px; border: 1px solid var(--line); border-radius: 6px; overflow: hidden;
            background: linear-gradient(var(--color), var(--color)), repeating-conic-gradient(#555 0 25%, #888 0 50%) 0 0 / 10px 10px; }
        .well input { position: absolute; inset: 0; width: 100%; height: 100%; opacity: 0; cursor: pointer; }
        .well:focus-within { outline: 2px solid var(--mark); outline-offset: 1px; }
        .hex { font-family: ui-monospace, monospace; font-size: 12px; }
        input::placeholder, textarea::placeholder { color: #7d8489; }
        input[type=range] { flex: 1; min-width: 0; accent-color: var(--mark); }
        input[type=number] { width: 54px; flex: none; padding-inline: 6px; appearance: textfield; }
        input::-webkit-inner-spin-button { display: none; }
        small { width: 22px; color: var(--muted); font-size: 11px; }
        textarea { min-height: 320px; resize: vertical; padding: 10px; font: 12px/1.6 ui-monospace, monospace; }

        .preset { display: grid; grid-template-columns: 54px 1fr; column-gap: 12px; padding: 10px; text-align: start; border: 1px solid var(--line); }
        .preset:hover { background: var(--raised); }
        .preset .swatches { grid-row: span 2; display: flex; border-radius: 5px; overflow: hidden; } .swatches i { flex: 1; }
        .preset > span:last-child { color: var(--muted); }
        .link { align-self: start; padding: 2px 0; color: var(--muted); text-decoration: underline; text-underline-offset: 3px; } .link:hover { color: var(--text); }

        footer { display: grid; gap: 10px; padding: 12px 16px; border-block-start: 1px solid var(--line); }
        .buttons { display: flex; gap: 8px; }
        .buttons button { flex: 1; padding: 8px; background: var(--raised); font-weight: 600; }
        .buttons button:not(:disabled):hover { background: var(--line); }
        .buttons .primary { background: var(--mark); color: #1d0f08; }
        .buttons .primary:not(:disabled):hover { background: #ff8259; }
        .message.error { color: #ffb4a3; }
    `

    customElements.define('live-theme-editor', LiveThemeEditor)
})()
