import assert from 'node:assert/strict'
import { readFileSync } from 'node:fs'
import test from 'node:test'
import { runInNewContext } from 'node:vm'

const source = readFileSync(new URL('../../resources/js/chilean-number-input.js', import.meta.url), 'utf8')
const window = {}
runInNewContext(source, { window, Event })
const editor = window.ChileanNumberInput

// Minimal input event model. These are unit tests, not browser/Livewire tests.
function field(value = '', precision = 0) {
    const listeners = new Map()
    const input = {
        value, selectionStart: value.length, selectionEnd: value.length,
        validity: '', feedback: 0, emitted: [],
        addEventListener(name, callback) {
            listeners.set(name, [...(listeners.get(name) ?? []), callback])
        },
        setCustomValidity(message) { this.validity = message },
        setAttribute() {}, removeAttribute() {},
        reportValidity() { this.feedback++ },
        setSelectionRange(start, end) { this.selectionStart = start; this.selectionEnd = end },
        dispatchEvent(event) {
            let stopped = false
            const wrapper = {
                type: event.type, data: event.data ?? null, inputType: event.inputType,
                clipboardData: event.clipboardData,
                preventDefault() {}, stopImmediatePropagation() { stopped = true },
            }
            for (const listener of listeners.get(event.type) ?? []) listener(wrapper)
            // Capture listeners must format before the Livewire/x-on bubble listener.
            if (event.type === 'input' && !stopped) this.emitted.push(this.value)
            return true
        },
        type(text) {
            this.dispatchEvent({ type: 'beforeinput', inputType: 'insertText', data: text })
        },
        paste(text) {
            this.dispatchEvent({ type: 'paste', clipboardData: { getData: () => text } })
        },
        delete(backwards = true) {
            this.dispatchEvent({ type: 'beforeinput', inputType: backwards ? 'deleteContentBackward' : 'deleteContentForward' })
        },
    }
    editor.mount(input, precision)
    return input
}

test('typing each digit groups thousands/millions; valid clipboard accepts both formats', () => {
    const input = field()
    for (const digit of '12500000') input.type(digit)
    assert.equal(input.value, '12.500.000')
    assert.equal(input.selectionStart, 10)
    assert.equal(input.emitted.at(-1), '12.500.000')
    for (const [source, expected] of [
        ['1000', '1.000'], ['100.000', '100.000'], ['1000000', '1.000.000'],
        ['1.000.000', '1.000.000'], ['-1000000', '-1.000.000'],
        ['90071992547409931234567890', '90.071.992.547.409.931.234.567.890'],
    ]) {
        const pasted = field()
        pasted.paste(source)
        assert.equal(pasted.value, expected)
        assert.equal(pasted.validity, '')
    }
})

test('manual thousands separator does not duplicate automatic groups', () => {
    for (const formatted of ['100.000', '1.000.000', '12.500.000', '-1.000.000']) {
        const input = field()
        for (const character of formatted) input.type(character)
        assert.equal(input.value, formatted)
        assert.equal(input.validity, '')
    }
})

test('invalid clipboard is rejected atomically without changing value, selection or wire state', () => {
    for (const invalid of ['1,000', '1.000,50', '1000.50', '$1000', 'CLP 1000', '1 000', '1000abc', '1e6', '1.00.000', '+1000', '1000\n']) {
        const input = field('12.345')
        input.setSelectionRange(1, 4)
        input.paste(invalid)
        assert.equal(input.value, '12.345', invalid)
        assert.equal(input.selectionStart, 1)
        assert.equal(input.selectionEnd, 4)
        assert.ok(input.validity)
        assert.equal(input.feedback, 1)
        assert.deepEqual(input.emitted, [])
        input.type('9')
        assert.equal(input.validity, '')
    }
})

test('integer character rejection and fallback never sanitize ambiguous decimals', () => {
    for (const character of [',', 'a', '$', ' ', '+', 'e', '@']) {
        const input = field('1.000')
        input.type(character)
        assert.equal(input.value, '1.000')
        assert.ok(input.validity)
    }
    for (const invalid of ['1000.50', '$1000', '1e6', '1,5', '12 345', '1.00.000']) {
        const input = field('1.000')
        input.value = invalid
        input.dispatchEvent({ type: 'input' })
        assert.equal(input.value, '1.000')
        assert.ok(input.validity)
        assert.deepEqual(input.emitted, [])
    }
})

test('cursor follows logical digits when inserting/replacing in the middle', () => {
    const input = field('1.234.567')
    input.setSelectionRange(3, 3)
    input.type('9')
    assert.equal(input.value, '12.934.567')
    assert.equal(input.selectionStart, 4)
    input.setSelectionRange(3, 6)
    input.paste('1000')
    assert.equal(input.value, '121.000.567')
    assert.equal(input.selectionStart, 7)
})

test('backspace/delete at grouping boundaries remove digits rather than trapping the caret', () => {
    const backwards = field('1.234')
    backwards.setSelectionRange(2, 2)
    backwards.delete()
    assert.equal(backwards.value, '234')
    assert.equal(backwards.selectionStart, 0)
    const forwards = field('1.234')
    forwards.setSelectionRange(1, 1)
    forwards.delete(false)
    assert.equal(forwards.value, '134')
    assert.equal(forwards.selectionStart, 1)
    const selected = field('1.234.567')
    selected.setSelectionRange(2, 6)
    selected.delete()
    assert.equal(selected.value, '1.567')
    assert.equal(selected.selectionStart, 1)
    const cut = field('1.234.567')
    cut.setSelectionRange(2, 6)
    cut.dispatchEvent({ type: 'beforeinput', inputType: 'deleteByCut' })
    assert.equal(cut.value, '1.567')
    assert.equal(cut.selectionStart, 1)
})

test('empty, zero, sign and leading zeroes do not undergo numeric coercion', () => {
    const input = field()
    input.type('-')
    input.type('0')
    assert.equal(input.value, '-0')
    input.setSelectionRange(0, input.value.length)
    input.delete()
    assert.equal(input.value, '')
    input.type('0')
    assert.equal(input.value, '0')
    input.type('0')
    assert.equal(input.value, '00')
})

test('decimal/surface precision is mode-specific and never rounded/truncated', () => {
    for (const [precision, valid, invalid] of [
        [2, '1.000.000,50', '1.000.000,501'],
        [4, '-1.000,1250', '-1.000,12501'],
    ]) {
        const input = field('', precision)
        input.paste(valid)
        assert.equal(input.value, valid)
        input.setSelectionRange(0, input.value.length)
        input.paste(invalid)
        assert.equal(input.value, valid)
        assert.ok(input.validity)
    }
    const decimal = field('', 2)
    for (const character of '1000,50') decimal.type(character)
    assert.equal(decimal.value, '1.000,50')
    decimal.type('1')
    assert.equal(decimal.value, '1.000,50')
    assert.ok(decimal.validity)
    assert.equal(editor.strict('1000.50', 2), false)
    assert.equal(editor.strict('0,0001', 4), true)
    assert.equal(editor.strict('0,0001', 2), false)
})

test('mount is idempotent and historical readonly inputs are never modified', () => {
    const input = field('1.234')
    editor.mount(input)
    input.type('5')
    assert.equal(input.value, '12.345')
    const historic = { readOnly: true, value: '1.234,56789' }
    editor.mount(historic)
    assert.equal(historic.value, '1.234,56789')
    assert.equal(historic.chileanNumberEditor, undefined)
})
