/**
 * String-only editor. Never coerce input through Number/parseFloat: CLP amounts
 * and decimal fractions must retain every digit, even above MAX_SAFE_INTEGER.
 */
(() => {
    const messages = {
        0: 'Ingrese un monto entero: solo dígitos y puntos de miles (signo menos opcional).',
        2: 'Ingrese un monto con punto de miles y hasta 2 decimales con coma.',
        4: 'Ingrese una superficie con punto de miles y hasta 4 decimales con coma.',
    }
    const strict = (value, precision) => value === '' || new RegExp(
        '^-?(?:\\d+|\\d{1,3}(?:\\.\\d{3})+)' + (precision ? '(?:,\\d{1,' + precision + '})?' : '') + '$',
    ).test(value)
    const editable = (value, precision) => new RegExp(
        '^-?\\d*' + (precision ? '(?:,\\d{0,' + precision + '})?' : '') + '$',
    ).test(value)
    const formattedEditable = (value, precision) => new RegExp(
        '^-?(?:\\d+|\\d{1,3}(?:\\.\\d{3})+)?' + (precision ? '(?:,\\d{0,' + precision + '})?' : '') + '$',
    ).test(value)
    const format = (value) => {
        const [integer, fraction] = value.replaceAll('.', '').split(',')
        return integer.replace(/\B(?=(\d{3})+(?!\d))/g, '.') + (fraction === undefined ? '' : ',' + fraction)
    }
    const logical = (value, position) => value.slice(0, position).replaceAll('.', '').length
    const position = (value, count) => {
        let index = 0
        while (index < value.length && count > 0) {
            if (value[index] !== '.') count--
            index++
        }
        return index
    }

    function mount(input, precision = 0) {
        if (input.chileanNumberEditor || input.readOnly || input.disabled) return
        input.chileanNumberEditor = true
        let previous = input.value
        let selection = [input.selectionStart ?? 0, input.selectionEnd ?? 0]
        const remember = () => {
            previous = input.value
            selection = [input.selectionStart ?? 0, input.selectionEnd ?? 0]
        }
        const clear = () => {
            input.setCustomValidity('')
            input.removeAttribute('aria-invalid')
        }
        const reject = () => {
            input.setCustomValidity(messages[precision])
            input.setAttribute('aria-invalid', 'true')
            input.reportValidity()
        }
        const write = (value, start, end = start) => {
            input.value = format(value)
            input.setSelectionRange(position(input.value, start), position(input.value, end))
        }
        const emit = () => input.dispatchEvent(new Event('input', { bubbles: true }))
        const insert = (text) => {
            const start = input.selectionStart ?? 0
            const end = input.selectionEnd ?? start
            const before = input.value.slice(0, start).replaceAll('.', '')
            const after = input.value.slice(end).replaceAll('.', '')
            const clean = text.replaceAll('.', '')
            const candidate = before + clean + after
            if (!editable(candidate, precision)) {
                reject()
                return
            }
            clear()
            write(candidate, before.length + clean.length)
            emit()
        }
        input.addEventListener('focus', remember)
        input.addEventListener('beforeinput', (event) => {
            remember()
            if (event.inputType?.startsWith('insert') && event.data !== null) {
                event.preventDefault()
                // A typed dot is a grouping separator, never a decimal point.
                if (event.data === '.') {
                    if (input.value.includes(',') || !/^-?\d{1,3}(?:\.\d{3})*$/.test(input.value.slice(0, input.selectionStart))) {
                        reject()
                    } else {
                        clear()
                    }
                    return
                }
                if (!/^-?\d*(?:,\d*)?$/.test(event.data) || (!precision && event.data.includes(','))) {
                    reject()
                    return
                }
                insert(event.data)
            } else if (event.inputType?.startsWith('delete')) {
                const start = input.selectionStart
                const end = input.selectionEnd
                if (start === end && !['deleteContentBackward', 'deleteContentForward'].includes(event.inputType)) return
                const backwards = event.inputType === 'deleteContentBackward'
                event.preventDefault()
                const raw = input.value.replaceAll('.', '')
                const cursor = logical(input.value, start)
                const selectionEnd = logical(input.value, end)
                const removeAt = start !== end ? cursor : (backwards ? Math.max(0, cursor - 1) : cursor)
                const removeUntil = start !== end ? selectionEnd : (backwards && cursor === 0 ? 0 : removeAt + 1)
                clear()
                write(raw.slice(0, removeAt) + raw.slice(removeUntil), removeAt)
                emit()
            }
        }, true)
        input.addEventListener('paste', (event) => {
            event.preventDefault()
            remember()
            const text = event.clipboardData?.getData('text/plain')
            if (text === undefined || !strict(text, precision)) {
                reject()
                return
            }
            insert(text)
        }, true)
        input.addEventListener('drop', (event) => {
            // Drag/drop has browser-specific caret placement. Do not let it
            // bypass clipboard validation or unexpectedly replace an amount.
            event.preventDefault()
            reject()
        }, true)
        input.addEventListener('input', (event) => {
            const raw = input.value.replaceAll('.', '')
            if (!formattedEditable(input.value, precision)) {
                event.stopImmediatePropagation()
                input.value = previous
                input.setSelectionRange(...selection)
                reject()
                return
            }
            const start = logical(input.value, input.selectionStart ?? 0)
            const end = logical(input.value, input.selectionEnd ?? 0)
            clear()
            write(raw, start, end)
            remember()
        }, true)
    }

    window.ChileanNumberInput = { mount, format, strict }
})()
