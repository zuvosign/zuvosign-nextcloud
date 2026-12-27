/*
 * SPDX-FileCopyrightText: 2026 ZuvoSign
 * SPDX-License-Identifier: AGPL-3.0-or-later
 *
 * ZuvoSign settings pages (personal and admin). Small and without a framework.
 */
import axios from '@nextcloud/axios'
import { generateUrl } from '@nextcloud/router'
import { say } from './words.js'

function status(id, key) {
	const el = document.getElementById(id)
	if (el) el.textContent = key ? say(key) : ''
}

async function call(method, path, data) {
	try {
		const r = await axios({ method, url: generateUrl('/apps/zuvosign' + path), data })
		return r.data
	} catch (e) {
		return { error: (e && e.response && e.response.data && e.response.data.error) || 'errNetwork' }
	}
}

function personal() {
	const form = document.getElementById('zuvosign-key-form')
	if (!form) return
	form.addEventListener('submit', async (ev) => {
		ev.preventDefault()
		const input = document.getElementById('zuvosign-key')
		const key = input.value.trim()
		if (!/^zs_(test|live)_[a-z2-9]{12}_[A-Za-z0-9]{40}$/.test(key)) {
			input.setAttribute('aria-invalid', 'true')
			return status('zuvosign-key-status', 'keyBadShape')
		}
		input.removeAttribute('aria-invalid')
		const r = await call('post', '/settings/personal', { apiKey: key })
		if (r.error) return status('zuvosign-key-status', r.error)
		input.value = ''
		input.placeholder = r.hint || ''
		status('zuvosign-key-status', 'saved')
	})
	const test = document.getElementById('zuvosign-test')
	if (test) test.addEventListener('click', async () => {
		const r = await call('post', '/settings/personal/test')
		status('zuvosign-key-status', r.error || 'keyOk')
	})
	const remove = document.getElementById('zuvosign-remove')
	if (remove) remove.addEventListener('click', async () => {
		const r = await call('delete', '/settings/personal')
		if (r.error) return status('zuvosign-key-status', r.error)
		document.getElementById('zuvosign-key').placeholder = 'zs_live_…'
		remove.remove()
		if (test) test.remove()
		status('zuvosign-key-status', 'saved')
	})
}

function admin() {
	const form = document.getElementById('zuvosign-admin-form')
	if (!form) return
	form.addEventListener('submit', async (ev) => {
		ev.preventDefault()
		const groups = [...form.querySelectorAll('input[name=groups]:checked')].map((i) => i.value)
		const r = await call('post', '/settings/admin', {
			enabled: document.getElementById('zuvosign-enabled').checked,
			groups,
			saveSigned: document.getElementById('zuvosign-save-signed').checked,
		})
		status('zuvosign-admin-status', r.error || 'saved')
	})
}

document.addEventListener('DOMContentLoaded', () => {
	personal()
	admin()
})
