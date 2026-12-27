/*
 * SPDX-FileCopyrightText: 2026 ZuvoSign
 * SPDX-License-Identifier: AGPL-3.0-or-later
 *
 * Two entries in the Files app's file menu: "Send for signature" (a PDF) and "Check signatures" (a PDF or .p7m).
 * Each opens a small dialog. Text from files and from the server is always set as text, never as markup.
 */
import axios from '@nextcloud/axios'
import { registerFileAction, Permission, FileType } from '@nextcloud/files'
import { generateUrl } from '@nextcloud/router'
import { say } from './words.js'
import { checkForm, isPdfNode, isCheckable, titleFrom, statusKey, overallKey } from './rules.js'

const ICON = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24"><path fill="currentColor" d="M5 3h9l5 5v5.2a6.5 6.5 0 0 0-2-.2V9h-4V5H5v14h6.3a6.5 6.5 0 0 0 .9 2H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2Zm12.5 11a4.5 4.5 0 1 1 0 9 4.5 4.5 0 0 1 0-9Zm2 2.6-2.6 2.6-1.4-1.4-.9.9 2.3 2.3 3.5-3.5-.9-.9ZM7 15h4v1.5H7V15Zm0-3h7v1.5H7V12Z"/></svg>'
const CHECK_ICON = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24"><path fill="currentColor" d="M12 2 4 5v6c0 5 3.4 9.7 8 11 4.6-1.3 8-6 8-11V5l-8-3Zm0 2.2 6 2.2V11c0 3.9-2.5 7.6-6 8.8-3.5-1.2-6-4.9-6-8.8V6.4l6-2.2Zm3.3 4.6L10.8 13l-2.1-2.1-1.4 1.4 3.5 3.5 5.9-5.9-1.4-1.1Z"/></svg>'

const api = (path) => generateUrl('/apps/zuvosign/api' + path)

async function call(method, path, data, params) {
	try {
		const r = await axios({ method, url: api(path), data, params })
		return r.data
	} catch (e) {
		return { error: (e && e.response && e.response.data && e.response.data.error) || 'errNetwork' }
	}
}

function el(tag, attrs, ...children) {
	const n = document.createElement(tag)
	for (const [k, v] of Object.entries(attrs || {})) {
		if (k === 'class') n.className = v
		else if (k === 'text') n.textContent = v
		else if (k.startsWith('on')) n.addEventListener(k.slice(2), v)
		else if (v !== false && v !== null && v !== undefined) n.setAttribute(k, v === true ? '' : String(v))
	}
	for (const c of children) if (c) n.append(c)
	return n
}

/** A modal dialog with a title, a body and a close button; focus goes back where it was. */
function dialog(title) {
	const before = document.activeElement
	const body = el('div', { class: 'zuvosign-body' })
	const close = el('button', { type: 'button', class: 'zuvosign-close', 'aria-label': say('close'), text: '×' })
	const d = el('dialog', { class: 'zuvosign-dialog', 'aria-labelledby': 'zuvosign-dialog-title' },
		el('div', { class: 'zuvosign-head' }, el('h2', { id: 'zuvosign-dialog-title', text: title }), close),
		body)
	const onKey = (ev) => { if (ev.key === 'Escape') { ev.preventDefault(); done() } }
	const done = () => {
		document.removeEventListener('keydown', onKey, true)
		d.close()
		d.remove()
		if (before && before.focus) before.focus()
	}
	close.addEventListener('click', done)
	d.addEventListener('cancel', (ev) => { ev.preventDefault(); done() })
	// Escape closes it even when the focused element was just replaced (the browser then sends no cancel).
	document.addEventListener('keydown', onKey, true)
	document.body.append(d)
	d.showModal()
	return { body, done, d }
}

function alertLine(key, vars) {
	return el('p', { class: 'zuvosign-alert', role: 'alert', text: say(key, vars) })
}

/* ---------------------------------------------------------------- send */

function signerRow(list, i, render) {
	const s = list[i]
	const name = el('input', { id: `zuvosign-s${i}-name`, type: 'text', maxlength: 120, autocomplete: 'name', value: s.name })
	const email = el('input', { id: `zuvosign-s${i}-email`, type: 'email', maxlength: 200, autocomplete: 'email', value: s.email })
	name.addEventListener('input', () => { list[i].name = name.value })
	email.addEventListener('input', () => { list[i].email = email.value })
	const row = el('div', { class: 'zuvosign-signer' },
		el('label', { for: name.id, text: say('nameLabel') }), name,
		el('label', { for: email.id, text: say('emailLabel') }), email)
	if (list.length > 1) {
		row.append(el('button', { type: 'button', class: 'zuvosign-link', text: say('removeSigner'), onclick: () => { list.splice(i, 1); render() } }))
	}
	return row
}

async function requestsList(node, box) {
	box.textContent = ''
	const r = await call('get', '/requests', undefined, { fileId: node.fileid })
	if (r.error) return box.append(alertLine(r.error))
	box.append(el('h3', { text: say('latestFile') }))
	if (!r.requests.length) return box.append(el('p', { class: 'zuvosign-muted', text: say('nothingYet') }))
	const ul = el('ul', { class: 'zuvosign-list' })
	for (const q of r.requests) {
		const li = el('li', {},
			el('span', { class: 'zuvosign-badge zuvosign-' + (/^[a-z]+$/.test(q.status) ? q.status : 'sent'), text: say(statusKey(q.status)) }),
			el('span', { class: 'zuvosign-date', text: new Date(q.createdAt * 1000).toLocaleString() }),
			el('a', { href: q.link, target: '_blank', rel: 'noopener noreferrer', text: say('openInZuvo') }))
		if (q.status === 'sent') {
			const b = el('button', { type: 'button', class: 'zuvosign-link', text: say('remind') })
			b.addEventListener('click', async () => {
				b.disabled = true
				const x = await call('post', '/remind', { envelope: q.envelope })
				b.textContent = say(x.error || 'reminded')
			})
			li.append(b)
		}
		ul.append(li)
	}
	box.append(ul)
}

async function openSend(node) {
	const { body } = dialog(say('sendTitle'))
	const state = await call('get', '/state')
	if (state.error) return body.append(alertLine(state.error))
	if (!state.hasKey) {
		return body.append(alertLine('connectFirst'), el('a', { href: generateUrl('/settings/user/zuvosign'), text: say('apiKeyLabel') }))
	}
	const signers = [{ name: '', email: '' }]
	const title = el('input', { id: 'zuvosign-title', type: 'text', maxlength: 150, required: true, value: titleFrom(node.basename) })
	const message = el('textarea', { id: 'zuvosign-message', maxlength: 2000, rows: 3 })
	const signersBox = el('div', { class: 'zuvosign-signers' })
	const add = el('button', { type: 'button', class: 'zuvosign-link', text: say('addSigner') })
	const errors = el('div', { 'aria-live': 'polite' })
	const send = el('button', { type: 'submit', class: 'button primary', text: say('sendNow') })
	const render = () => {
		signersBox.textContent = ''
		signers.forEach((_, i) => signersBox.append(signerRow(signers, i, render)))
		add.hidden = signers.length >= state.maxSigners
	}
	add.addEventListener('click', () => {
		signers.push({ name: '', email: '' })
		render()
		document.getElementById(`zuvosign-s${signers.length - 1}-name`)?.focus()
	})
	render()
	const listBox = el('div', { class: 'zuvosign-requests' })
	const form = el('form', { class: 'zuvosign-form', novalidate: true },
		el('p', { class: 'zuvosign-file', text: node.basename }),
		el('label', { for: 'zuvosign-title', text: say('titleLabel') }), title,
		el('fieldset', {}, el('legend', { text: say('signersLabel') }), signersBox, add),
		el('label', { for: 'zuvosign-message', text: say('messageLabel') }), message,
		el('p', { class: 'zuvosign-muted', text: say('autoNote') }),
		el('p', { class: 'zuvosign-muted', text: say('consent') }),
		errors, send)
	form.addEventListener('submit', async (ev) => {
		ev.preventDefault()
		errors.textContent = ''
		const v = checkForm({ title: title.value, message: message.value, signers })
		if (!v.ok) {
			errors.append(alertLine(v.errors[0].key))
			const target = v.errors[0].field === 'title' ? title : v.errors[0].field === 'message' ? message : document.getElementById(`zuvosign-s${v.errors[0].index ?? 0}-${v.errors[0].field === 'email' ? 'email' : 'name'}`)
			target?.setAttribute('aria-invalid', 'true')
			target?.focus()
			return
		}
		send.disabled = true
		send.textContent = say('sending')
		const r = await call('post', '/send', { fileId: node.fileid, ...v.value })
		send.disabled = false
		send.textContent = say('sendNow')
		if (r.error) return errors.append(alertLine(r.error, { mb: state.maxMb }))
		const ok = el('p', { class: 'zuvosign-ok', role: 'status', tabindex: '-1', text: say('sentText') })
		form.replaceWith(ok)
		ok.focus()
		requestsList(node, listBox)
	})
	body.append(form, listBox)
	title.focus()
	requestsList(node, listBox)
}

/* ---------------------------------------------------------------- check */

async function openCheck(node) {
	const { body } = dialog(say('checkTitle'))
	const state = await call('get', '/state')
	if (state.error) return body.append(alertLine(state.error))
	if (!state.hasKey) return body.append(alertLine('connectFirst'))
	const wait = el('p', { role: 'status', text: say('checking') })
	body.append(el('p', { class: 'zuvosign-file', text: node.basename }), el('p', { class: 'zuvosign-muted', text: say('checkConsent') }), wait)
	const r = await call('post', '/verify', { fileId: node.fileid })
	wait.remove()
	if (r.error) return body.append(alertLine(r.error, { mb: state.maxMb }))
	body.append(el('p', { class: 'zuvosign-verdict zuvosign-' + r.overall, role: 'status', text: say(overallKey(r.overall)) }))
	if (r.signers.length) {
		const ul = el('ul', { class: 'zuvosign-list' })
		for (const s of r.signers) ul.append(el('li', { text: s.time ? `${s.name} · ${new Date(s.time).toLocaleString()}` : s.name }))
		body.append(el('h3', { text: say('vSigners') }), ul)
	}
	body.append(el('a', { href: 'https://zuvosign.com/verify', target: '_blank', rel: 'noopener noreferrer', text: say('vFull') }))
}

/* ---------------------------------------------------------------- the menu */

const one = (nodes) => nodes.length === 1 && nodes[0].type === FileType.File && (nodes[0].permissions & Permission.READ) !== 0

registerFileAction({
	id: 'zuvosign-send',
	displayName: () => say('sendTitle'),
	iconSvgInline: () => ICON,
	enabled: ({ nodes }) => one(nodes) && isPdfNode(nodes[0]),
	exec: async ({ nodes }) => { await openSend(nodes[0]); return null },
	order: 60,
})

registerFileAction({
	id: 'zuvosign-check',
	displayName: () => say('checkTitle'),
	iconSvgInline: () => CHECK_ICON,
	enabled: ({ nodes }) => one(nodes) && isCheckable(nodes[0]),
	exec: async ({ nodes }) => { await openCheck(nodes[0]); return null },
	order: 61,
})
