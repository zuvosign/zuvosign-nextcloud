/*
 * SPDX-FileCopyrightText: 2026 ZuvoSign
 * SPDX-License-Identifier: AGPL-3.0-or-later
 *
 * The dialog's rules without the page (the server checks again). Tested with node --test.
 */
const EMAIL = /^[^\s@<>()",;:]{1,64}@[A-Za-z0-9](?:[A-Za-z0-9-]{0,61}[A-Za-z0-9])?(?:\.[A-Za-z0-9](?:[A-Za-z0-9-]{0,61}[A-Za-z0-9])?)+$/
export const MAX_SIGNERS = 5

export function checkForm(f) {
	const errors = []
	const title = String(f.title || '').trim()
	if (!title) errors.push({ field: 'title', key: 'errTitle' })
	else if (title.length > 150) errors.push({ field: 'title', key: 'errTitleLong' })
	const signers = (f.signers || []).map((s) => ({ name: String(s.name || '').trim(), email: String(s.email || '').trim().toLowerCase() })).filter((s) => s.name || s.email)
	if (!signers.length) errors.push({ field: 'name', index: 0, key: 'errNoSigner' })
	if (signers.length > MAX_SIGNERS) errors.push({ field: 'name', index: MAX_SIGNERS, key: 'errTooMany' })
	const seen = new Set()
	signers.forEach((s, i) => {
		if (s.name.length < 2 || s.name.length > 120 || /[\u0000-\u001f<>]/.test(s.name)) errors.push({ field: 'name', index: i, key: 'errName' })
		if (!EMAIL.test(s.email) || s.email.length > 200) errors.push({ field: 'email', index: i, key: 'errEmail' })
		else if (seen.has(s.email)) errors.push({ field: 'email', index: i, key: 'errTwice' })
		seen.add(s.email)
	})
	const message = String(f.message || '').trim()
	if (message.length > 2000) errors.push({ field: 'message', key: 'errMessage' })
	return { ok: !errors.length, errors, value: { title, signers, message } }
}

export const isPdfNode = (n) => n.mime === 'application/pdf' || /\.pdf$/i.test(n.basename || '')
export const isCheckable = (n) => isPdfNode(n) || /\.(p7m|p7s)$/i.test(n.basename || '')
export const titleFrom = (name) => String(name || '').replace(/\.pdf$/i, '').replace(/_+/g, ' ').replace(/\s+/g, ' ').trim().slice(0, 150)

const STATUS = { draft: 'stDraft', sent: 'stSent', completed: 'stCompleted', declined: 'stDeclined', voided: 'stVoided', expired: 'stExpired' }
export const statusKey = (s) => STATUS[s] || 'stSent'
const OVERALL = { intact: 'vIntact', changed: 'vChanged', not_signed: 'vNotSigned' }
export const overallKey = (o) => OVERALL[o] || 'vUnknown'
