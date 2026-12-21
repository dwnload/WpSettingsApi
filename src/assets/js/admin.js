/* global jQuery, localStorage */
/**
 * WP Settings API admin page.
 * Section tabs (remembered per settings page, linkable by URL hash), text array fields and repeater fields.
 * No jQuery needed except to start core's wpColorPicker.
 */
(function () {
  'use strict'

  const PREFIX = 'Dwnload_WP_Settings_Api__'
  const READY_ATTRIBUTE = 'data-tabs-ready'
  const TAB_EVENT = 'dwnload-wp-settings-api:tab'

  const container = document.querySelector('.' + PREFIX + 'container')
  if (!container) {
    return
  }

  const body = container.querySelector('.' + PREFIX + 'body')
  const menu = container.querySelector('.' + PREFIX + 'menu')
  const tabs = menu ? Array.from(menu.querySelectorAll('a[data-tab-id]')) : []
  const groups = Array.from(container.querySelectorAll('.' + PREFIX + 'group'))

  // One remembered tab per settings page (the "page" query arg), so plugins don't overwrite each other's.
  const storageKey = '_wpSettingApiActiveTab:' +
    (new URLSearchParams(window.location.search).get('page') || window.location.pathname)

  /**
   * localStorage can be missing or throw (disabled storage, private browsing).
   */
  const storage = {
    get () {
      try {
        return localStorage.getItem(storageKey) || ''
      } catch (error) {
        return ''
      }
    },
    set (value) {
      try {
        localStorage.setItem(storageKey, value)
      } catch (error) {
        // Not remembered; nothing else to do.
      }
    }
  }

  const findTab = (id) => tabs.find((tab) => tab.dataset.tabId === id)

  // The URL hash holds the section ID without the prefix (e.g. "#my_section"): matching no element, it doesn't
  // make the browser jump on reload. The full group ID is accepted too.
  const hashToId = (hash) => (findTab(hash) ? hash : PREFIX + hash)

  /**
   * Show one section and mark its tab as selected.
   *
   * @param {string} id The section group's element ID.
   * @param {{focus?: boolean, remember?: boolean}} options
   */
  function activate (id, { focus = false, remember = false } = {}) {
    const tab = findTab(id) || tabs[0]
    if (!tab) {
      return
    }

    tabs.forEach((item) => {
      const selected = item === tab
      item.classList.toggle('active', selected)
      item.setAttribute('aria-selected', String(selected))
      item.tabIndex = selected ? 0 : -1
    })
    groups.forEach((group) => {
      group.hidden = group.id !== tab.dataset.tabId
    })

    if (focus) {
      tab.focus()
    }
    if (remember) {
      storage.set(tab.dataset.tabId)
      // Keep the section in the URL (without jumping) so the page can be linked to it.
      window.history.replaceState(null, '', '#' + tab.dataset.tabId.replace(PREFIX, ''))
    }

    container.dispatchEvent(new CustomEvent(TAB_EVENT, { bubbles: true, detail: { id: tab.dataset.tabId } }))
  }

  /**
   * Turn the section menu into accessible tabs.
   */
  function initTabs () {
    if (!menu || tabs.length === 0) {
      return
    }

    menu.setAttribute('role', 'tablist')
    menu.setAttribute('aria-orientation', 'vertical')
    tabs.forEach((tab) => {
      const group = document.getElementById(tab.dataset.tabId)
      tab.id = tab.id || tab.dataset.tabId + '-tab'
      tab.setAttribute('role', 'tab')
      tab.setAttribute('aria-controls', tab.dataset.tabId)
      if (tab.parentElement) {
        tab.parentElement.setAttribute('role', 'presentation')
      }
      if (group) {
        group.setAttribute('role', 'tabpanel')
        group.setAttribute('aria-labelledby', tab.id)
      }
    })

    menu.addEventListener('click', (event) => {
      const tab = event.target.closest('a[data-tab-id]')
      if (!tab) {
        return
      }
      event.preventDefault()
      activate(tab.dataset.tabId, { remember: true })
    })

    // Arrow keys move between tabs, Home/End jump to the first/last one.
    menu.addEventListener('keydown', (event) => {
      const index = tabs.indexOf(event.target)
      if (index === -1) {
        return
      }
      const last = tabs.length - 1
      const next = {
        ArrowDown: index === last ? 0 : index + 1,
        ArrowRight: index === last ? 0 : index + 1,
        ArrowUp: index === 0 ? last : index - 1,
        ArrowLeft: index === 0 ? last : index - 1,
        Home: 0,
        End: last
      }[event.key]
      if (next === undefined) {
        return
      }
      event.preventDefault()
      activate(tabs[next].dataset.tabId, { focus: true, remember: true })
    })

    // A section in the URL hash wins over the remembered one.
    const hash = hashToId(decodeURIComponent(window.location.hash.slice(1)))
    activate(findTab(hash) ? hash : storage.get())

    // Follow the hash when it changes on the open page (a typed URL or a link to another section).
    window.addEventListener('hashchange', () => {
      const id = hashToId(decodeURIComponent(window.location.hash.slice(1)))
      if (findTab(id)) {
        activate(id)
      }
    })

    if (body) {
      body.setAttribute(READY_ATTRIBUTE, '')
    }
  }

  /**
   * Text array fields: "Add" copies the last row, "Remove" deletes its own row.
   */
  function initTextArrays () {
    container.addEventListener('click', (event) => {
      const add = event.target.closest('a[class*="docopy-"]')
      if (add) {
        event.preventDefault()
        const list = add.previousElementSibling
        const rows = list ? Array.from(list.querySelectorAll(':scope > li[data-repeatable]')) : []
        if (rows.length === 0) {
          return
        }
        const keys = rows.map((row) => parseInt(row.dataset.repeatable, 10) || 0)
        const key = String(Math.max(...keys) + 1)
        const row = rows[rows.length - 1].cloneNode(true)
        row.dataset.repeatable = key
        row.querySelectorAll('input').forEach((input) => {
          input.value = ''
        })
        row.querySelectorAll('a[data-key]').forEach((link) => {
          link.dataset.key = key
        })
        list.appendChild(row)
        const input = row.querySelector('input')
        if (input) {
          input.focus()
        }
        return
      }

      const remove = event.target.closest('a[class*="dodelete-"]')
      if (remove) {
        event.preventDefault()
        // Only this field's row (the old code removed the row with that key from every field).
        const row = remove.closest('li[data-repeatable]')
        if (!row) {
          return
        }
        if (row.parentElement.querySelectorAll(':scope > li[data-repeatable]').length > 1) {
          row.remove()
        } else {
          // Keep the last row so "Add" still has one to copy; just empty it.
          row.querySelectorAll('input').forEach((input) => {
            input.value = ''
          })
        }
      }
    })
  }

  /**
   * Reset a cloned control without losing the values checkboxes, radios and options submit.
   *
   * @param {HTMLElement} control
   */
  function resetControl (control) {
    if (control.matches('input[type="checkbox"], input[type="radio"]')) {
      control.checked = false
    } else if (control.matches('select')) {
      control.selectedIndex = -1
    } else if (control.matches('input:not([type="button"]):not([type="submit"]), textarea')) {
      control.value = ''
    }
  }

  /**
   * Repeater fields: "Add" copies the first group, "Remove" deletes a group (never the last one).
   */
  function initRepeaters () {
    container.addEventListener('click', (event) => {
      const add = event.target.closest('.FieldType_repeater [data-add]')
      if (add) {
        event.preventDefault()
        const repeater = add.closest('.FieldType_repeater')
        const items = repeater.querySelectorAll('[data-repeatable]')
        const count = items.length
        const clone = items[0].cloneNode(true)
        clone.querySelectorAll('[id]').forEach((element) => {
          element.id = element.id + '_' + count
        })
        clone.querySelectorAll('[name]').forEach((element) => {
          element.name = element.name.replace(/\d/g, count)
        })
        clone.querySelectorAll('input, select, textarea').forEach(resetControl)
        repeater.insertBefore(clone, add)
        return
      }

      const remove = event.target.closest('.FieldType_repeater [data-remove]')
      if (remove) {
        event.preventDefault()
        const repeater = remove.closest('.FieldType_repeater')
        if (repeater.querySelectorAll('[data-repeatable]').length > 1) {
          remove.closest('[data-repeatable]').remove()
        }
      }
    })
  }

  /**
   * Core's color picker (with the alpha channel add-on) is a jQuery plugin.
   */
  function initColorPickers () {
    if (typeof jQuery !== 'undefined' && typeof jQuery.fn.wpColorPicker === 'function') {
      jQuery(container).find('input.color-picker').wpColorPicker()
    }
  }

  function init () {
    initTabs()
    initTextArrays()
    initRepeaters()
    initColorPickers()
  }

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', init)
  } else {
    init()
  }
}())
