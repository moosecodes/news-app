// First-party analytics (stored by app/Services/Analytics/Recorder.php).
//
// - Everyone: page views and link clicks, as anonymous counts.
// - Only after the visitor accepts the consent banner: where the mouse is
//   (sampled every 250 ms), where they click, and how far they scroll.
// - Nothing at all when the browser sends Do Not Track or Global Privacy
//   Control, on admin pages, or inside the admin heatmap preview.
//
// Positions are sent as cells of a grid, never as a trail: x is the share of
// the content column (0-99), y is 10 px rows from the top of the page.

import { router } from '@inertiajs/vue3'

const CONSENT_KEY = 'cipher.tracking-consent'
const ENDPOINT = '/api/t'
const SAMPLE_MS = 250
const FLUSH_MS = 10000
const IDLE_MS = 10000
const ROW_PX = 10
const MAX_ROW = 5000

let started = false
let state = null
let pendingChoice = null
const listeners = new Set()

export const trackingBlocked = () =>
  typeof window === 'undefined' ||
  navigator.globalPrivacyControl === true ||
  navigator.doNotTrack === '1' ||
  window.doNotTrack === '1'

const disabledHere = () =>
  window.location.pathname.startsWith('/admin') ||
  new URLSearchParams(window.location.search).has('heatmap')

/** True when the banner should be shown: tracking is possible and nobody chose yet. */
export const consentUndecided = () => !trackingBlocked() && !disabledHere() && getConsent() === null

export const getConsent = () => {
  try {
    return localStorage.getItem(CONSENT_KEY)
  } catch {
    return null
  }
}

export const setConsent = (choice) => {
  try {
    localStorage.setItem(CONSENT_KEY, choice)
  } catch {
    // Private mode: the choice lasts for this page only.
  }
  pendingChoice = choice
  listeners.forEach((fn) => fn(choice))
  flush(false)
}

/** Shows the banner again (the footer's "Privacy settings"). */
export const resetConsent = () => {
  try {
    localStorage.removeItem(CONSENT_KEY)
  } catch {
    // Storage blocked: nothing was saved, so there is nothing to clear.
  }
  listeners.forEach((fn) => fn(null))
}

export const onConsentChange = (fn) => {
  listeners.add(fn)
  return () => listeners.delete(fn)
}

const consented = () => getConsent() === 'granted'

const device = () => {
  const w = window.innerWidth
  return w < 640 ? 'mobile' : w < 1024 ? 'tablet' : 'desktop'
}

// Same rules as Recorder::normalizePath: ids and tokens become placeholders.
export const normalizePath = (path) =>
  path
    .split('/')
    .map((s) => (/^\d+$/.test(s) ? '{id}' : /^[A-Za-z0-9_\-.]{20,}$/.test(s) ? '{token}' : s))
    .join('/')

// The heatmap is drawn over this element, so positions are relative to it.
export const contentRoot = (doc = document) => doc.querySelector('main') ?? doc.documentElement

const newView = () => ({
  path: normalizePath(window.location.pathname),
  device: device(),
  viewSent: false,
  // Whether this view was counted as opted in (also when Allow comes mid-view).
  trackedSent: false,
  scrollSent: false,
  moves: new Map(),
  clicks: [],
  links: [],
  maxScroll: 0,
})

const cell = (clientX, clientY) => {
  const rect = contentRoot().getBoundingClientRect()
  if (rect.width <= 0) return null
  const fx = (clientX - rect.left) / rect.width
  if (fx < 0 || fx >= 1) return null
  const y = Math.floor((clientY + window.scrollY) / ROW_PX)
  if (y < 0 || y > MAX_ROW) return null
  return [Math.floor(fx * 100), y]
}

const send = (payload) => {
  const body = JSON.stringify(payload)
  if (navigator.sendBeacon?.(ENDPOINT, new Blob([body], { type: 'application/json' }))) return
  fetch(ENDPOINT, { method: 'POST', body, keepalive: true, headers: { 'Content-Type': 'application/json' } }).catch(() => {})
}

/** Sends what was collected. `final` adds the scroll depth, once per view. */
const flush = (final) => {
  if (!state) return
  const consent = consented()
  const payload = { path: state.path, device: state.device, consent }

  if (!state.viewSent) {
    payload.view = true
    payload.referrer = document.referrer || null
    state.viewSent = true
  }
  if (pendingChoice) {
    payload.consent_choice = pendingChoice
    pendingChoice = null
  }
  if (state.links.length) payload.links = state.links.splice(0)
  if (consent) {
    if (!state.trackedSent) {
      payload.tracked_view = true
      state.trackedSent = true
    }
    if (state.moves.size) {
      payload.moves = [...state.moves].slice(0, 1500).map(([k, n]) => [...k.split(':').map(Number), Math.min(n, 1000)])
      state.moves.clear()
    }
    if (state.clicks.length) payload.clicks = state.clicks.splice(0, 200)
    if (final && !state.scrollSent) {
      payload.scroll = Math.round(state.maxScroll)
      state.scrollSent = true
    }
  } else {
    state.moves.clear()
    state.clicks = []
  }

  const hasData = payload.view || payload.tracked_view || payload.consent_choice || payload.links || payload.moves || payload.clicks || payload.scroll !== undefined
  if (hasData) send(payload)
}

export function startTracking() {
  if (started || trackingBlocked()) return
  started = true

  let pointer = null
  let lastActive = 0
  const active = () => {
    lastActive = Date.now()
  }

  const measureScroll = () => {
    const doc = document.documentElement
    const seen = window.scrollY + window.innerHeight
    const share = doc.scrollHeight > 0 ? Math.min(100, (100 * seen) / doc.scrollHeight) : 100
    if (state) state.maxScroll = Math.max(state.maxScroll, share)
  }

  // Inertia fires this on the first page and on every client-side visit.
  router.on('navigate', () => {
    if (state) flush(true)
    state = disabledHere() ? null : newView()
    if (state) {
      requestAnimationFrame(measureScroll)
      flush(false) // counts the view straight away
    }
  })

  window.addEventListener('mousemove', (e) => {
    pointer = { x: e.clientX, y: e.clientY }
    active()
  }, { passive: true })
  document.documentElement.addEventListener('mouseleave', () => {
    pointer = null
  })
  window.addEventListener('scroll', () => {
    active()
    measureScroll()
  }, { passive: true })
  window.addEventListener('keydown', active, { passive: true })

  document.addEventListener('click', (e) => {
    if (!state) return
    if (consented()) {
      const c = cell(e.clientX, e.clientY)
      if (c && e.isTrusted) state.clicks.push(c)
    }
    const tracked = e.target.closest?.('[data-track]')
    const link = e.target.closest?.('a[href]')
    if (tracked) {
      state.links.push({ href: `event:${tracked.dataset.track}`, label: tracked.dataset.trackLabel ?? null })
    } else if (link) {
      state.links.push({
        href: link.href,
        // innerText keeps the line breaks between a card's parts, unlike textContent.
        label: (link.getAttribute('aria-label') || link.innerText || '').replace(/\s+/g, ' ').trim().slice(0, 120),
        article_id: link.dataset.articleId ? Number(link.dataset.articleId) : null,
      })
    }
    // An outbound link may unload the page: send now.
    if (link && link.target !== '_blank' && link.origin !== window.location.origin) flush(false)
  }, { capture: true })

  // Dwell: one hit per 250 ms that the mouse rests in a cell, while the page
  // is visible and the visitor has done something in the last 10 seconds.
  setInterval(() => {
    if (!state || !pointer || !consented() || document.visibilityState !== 'visible') return
    if (Date.now() - lastActive > IDLE_MS) return
    const c = cell(pointer.x, pointer.y)
    if (!c) return
    const key = `${c[0]}:${c[1]}`
    state.moves.set(key, (state.moves.get(key) ?? 0) + 1)
  }, SAMPLE_MS)

  setInterval(() => flush(false), FLUSH_MS)
  document.addEventListener('visibilitychange', () => {
    if (document.visibilityState === 'hidden') flush(true)
  })
  window.addEventListener('pagehide', () => flush(true))
}
