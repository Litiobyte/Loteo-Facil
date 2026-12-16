import assert from 'node:assert/strict'
import { spawn } from 'node:child_process'
import { existsSync, readFileSync } from 'node:fs'
import { mkdtemp, rm } from 'node:fs/promises'
import { tmpdir } from 'node:os'
import { join } from 'node:path'
import test from 'node:test'

const edge = process.env.EDGE_PATH

// No browser dependency: use an installed Chromium/Edge through its DevTools
// protocol. This covers real DOM/Alpine events, not HTTP Livewire round trips.
test('real browser: Alpine sync, clipboard rejection, selection and native deletion', {
    skip: (!edge || !existsSync(edge)) && 'Set EDGE_PATH to an installed Chromium/Edge executable.',
    timeout: 30000,
}, async (t) => {
    const preferredTemp = join(tmpdir(), 'opencode')
    const profile = await mkdtemp(join(existsSync(preferredTemp) ? preferredTemp : tmpdir(), 'chilean-input-browser-'))
    const browser = spawn(edge, [
        '--headless=new', '--disable-gpu', '--no-first-run', '--no-default-browser-check',
        '--remote-debugging-port=0', `--user-data-dir=${profile}`, 'about:blank',
    ], { stdio: ['ignore', 'ignore', 'pipe'] })
    let socket
    t.after(async () => {
        socket?.close()
        browser.kill()
        // Edge can hold its profile briefly while exiting; no application data.
        await rm(profile, { recursive: true, force: true, maxRetries: 5, retryDelay: 200 })
    })
    const endpoint = await new Promise((resolve, reject) => {
        let output = ''
        browser.stderr.on('data', (chunk) => {
            output += chunk
            const match = output.match(/DevTools listening on (ws:\/\/[^\s]+)/)
            if (match) resolve(match[1])
        })
        browser.once('error', reject)
        browser.once('exit', (code) => reject(new Error(`Browser exited before DevTools connected: ${code}`)))
    })
    t.diagnostic('Browser DevTools endpoint ready')
    socket = new WebSocket(endpoint)
    await new Promise((resolve, reject) => {
        socket.addEventListener('open', resolve, { once: true })
        socket.addEventListener('error', reject, { once: true })
    })
    let nextId = 0
    let sessionId
    const pending = new Map()
    socket.addEventListener('message', ({ data }) => {
        const message = JSON.parse(data)
        if (!message.id) return
        const promise = pending.get(message.id)
        pending.delete(message.id)
        if (message.error) promise.reject(new Error(JSON.stringify(message.error)))
        else promise.resolve(message.result)
    })
    const send = (method, params = {}) => new Promise((resolve, reject) => {
        const id = ++nextId
        pending.set(id, { resolve, reject })
        socket.send(JSON.stringify({ id, method, params, sessionId }))
    })
    const { targetId } = await send('Target.createTarget', { url: 'about:blank' })
    ;({ sessionId } = await send('Target.attachToTarget', { targetId, flatten: true }))
    t.diagnostic('Browser target attached')
    const evaluate = async (expression) => {
        const result = await send('Runtime.evaluate', { expression, returnByValue: true, awaitPromise: true })
        if (result.exceptionDetails) throw new Error(JSON.stringify(result.exceptionDetails))
        return result.result.value
    }
    const livewire = readFileSync(new URL('../../vendor/livewire/livewire/dist/livewire.js', import.meta.url), 'utf8')
    const editor = readFileSync(new URL('../../resources/js/chilean-number-input.js', import.meta.url), 'utf8')
    const { frameTree } = await send('Page.getFrameTree')
    await send('Page.setDocumentContent', {
        frameId: frameTree.frame.id,
        html: `<!doctype html><html><body>
            <script>window.livewireScriptConfig = {};</script>
            <script>${livewire}</script><script>${editor}</script>
            <div x-data="{ amount: '', decimal: '', surface: '' }">
                <input id="integer" x-init="window.ChileanNumberInput.mount($el, 0)" x-model="amount">
                <output id="synced" x-text="amount"></output>
                <input id="decimal" x-init="window.ChileanNumberInput.mount($el, 2)" x-model="decimal">
                <input id="surface" x-init="window.ChileanNumberInput.mount($el, 4)" x-model="surface">
                <template x-if="true"><input id="manual" value="1.000,00"
                    x-init="window.ChileanNumberInput.mount($el, 2)" x-on:input="amount = $event.target.value"></template>
                <input id="historic" readonly value="1.234,56789" x-init="window.ChileanNumberInput.mount($el, 0)">
            </div><script>Alpine.start()</script></body></html>`,
    })
    t.diagnostic('Alpine fixture rendered')
    await evaluate('Alpine.nextTick()')
    const state = (id = 'integer') => evaluate(`(() => {
        const input = document.getElementById(${JSON.stringify(id)});
        return { value: input.value, start: input.selectionStart, end: input.selectionEnd,
            error: input.validationMessage, synced: document.getElementById('synced').textContent };
    })()`)
    const select = (id, start, end = start) => evaluate(`(() => {
        const input = document.getElementById(${JSON.stringify(id)});
        input.focus(); input.setSelectionRange(${start}, ${end});
    })()`)
    const paste = (id, text) => evaluate(`(() => {
        const data = new DataTransfer(); data.setData('text/plain', ${JSON.stringify(text)});
        document.getElementById(${JSON.stringify(id)}).dispatchEvent(new ClipboardEvent('paste', { clipboardData: data, bubbles: true, cancelable: true }));
    })()`)

    await select('integer', 0)
    for (const digit of '12500000') await send('Input.insertText', { text: digit })
    await evaluate('Alpine.nextTick()')
    assert.deepEqual(await state(), { value: '12.500.000', start: 10, end: 10, error: '', synced: '12.500.000' })
    for (const invalid of ['1,000', '1.000,50', '1000.50', '$1000', 'CLP 1000', '1 000', '1000abc', '1e6']) {
        await select('integer', 0, 10)
        await paste('integer', invalid)
        const current = await state()
        assert.equal(current.value, '12.500.000', invalid)
        assert.equal(current.synced, '12.500.000', invalid)
        assert.ok(current.error, invalid)
        assert.equal(current.start, 0)
        assert.equal(current.end, 10)
    }
    await paste('integer', '1000000')
    assert.equal((await state()).value, '1.000.000')
    await select('integer', 3)
    await send('Input.insertText', { text: '9' })
    assert.equal((await state()).value, '10.900.000')
    assert.equal((await state()).start, 4)
    await select('integer', 3)
    await send('Input.dispatchKeyEvent', { type: 'keyDown', key: 'Backspace', code: 'Backspace', windowsVirtualKeyCode: 8 })
    await send('Input.dispatchKeyEvent', { type: 'keyUp', key: 'Backspace', code: 'Backspace', windowsVirtualKeyCode: 8 })
    assert.equal((await state()).value, '1.900.000')
    assert.equal((await state()).start, 1)

    await select('decimal', 0)
    await paste('decimal', '1.000,50')
    assert.equal((await state('decimal')).value, '1.000,50')
    await send('Input.insertText', { text: '1' })
    assert.ok((await state('decimal')).error)
    await select('surface', 0)
    await paste('surface', '-1.000,1250')
    assert.equal((await state('surface')).value, '-1.000,1250')
    await select('manual', 0, 8)
    await paste('manual', '2.500,25')
    await evaluate('Alpine.nextTick()')
    assert.equal((await state('manual')).synced, '2.500,25')
    assert.equal(await evaluate('document.getElementById("historic").chileanNumberEditor ?? null'), null)
    assert.equal((await state('historic')).value, '1.234,56789')
    // Closing a browser need not produce a protocol response.
    socket.send(JSON.stringify({ id: ++nextId, method: 'Browser.close' }))
})
