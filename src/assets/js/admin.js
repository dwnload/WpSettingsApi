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
          // Each row's input ID ends with its key: section[field][key].
          input.id = input.id.replace(/\[[^[\]]*\]$/, '[' + key + ']')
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
   * Start core's color picker (with the alpha channel add-on) on inputs under root. It's a jQuery plugin.
   *
   * @param {Element} root
   */
  function initColorPickers (root) {
    if (typeof jQuery !== 'undefined' && typeof jQuery.fn.wpColorPicker === 'function') {
      jQuery(root).find('input.color-picker').wpColorPicker()
    }
  }

  /**
   * Repeater fields: add a row from the template, remove, move up/down, collapse, and keep row titles current.
   * Rows keep their index in their input names; the order on the page is the order that's saved.
   */
  function initRepeaters () {
    const INDEX_PLACEHOLDER = '__INDEX__'
    const REPEATER_EVENT = 'dwnload-wp-settings-api:repeater'
    // Sub-field types whose value titles a row (Repeater::TITLE_TYPES, as SettingField::getType() returns them).
    const TITLE_TYPES = ['text', 'email', 'url', 'number', 'date', 'datetimeLocal', 'textarea']
    const titleSelector = TITLE_TYPES
      .map((type) => '.FieldType_repeater__field--' + type + ' :is(input, textarea)')
      .join(', ')

    const announce = (repeater, action, row) => {
      repeater.dispatchEvent(new CustomEvent(REPEATER_EVENT, { bubbles: true, detail: { action, row } }))
    }

    /**
     * Title a row with its first filled-in text value, or the title it was rendered with.
     *
     * @param {Element} row
     */
    const updateTitle = (row) => {
      const title = row.querySelector('.FieldType_repeater__title')
      if (!title) {
        return
      }
      if (title.dataset.fallback === undefined) {
        title.dataset.fallback = title.textContent
      }
      const filled = Array.from(row.querySelectorAll(titleSelector)).find((input) => input.value.trim() !== '')
      title.textContent = filled ? filled.value.trim() : title.dataset.fallback
    }

    /**
     * Add a row built from the repeater's template, with the next free index.
     *
     * @param {Element} repeater
     */
    const addRow = (repeater) => {
      const template = repeater.querySelector('template.FieldType_repeater__template')
      const rows = repeater.querySelector('.FieldType_repeater__rows')
      if (!template || !rows) {
        return
      }
      const index = String(parseInt(repeater.dataset.nextIndex, 10) || 0)
      repeater.dataset.nextIndex = String(Number(index) + 1)

      const markup = document.createElement('template')
      markup.innerHTML = template.innerHTML.split(INDEX_PLACEHOLDER).join(index)
      const row = markup.content.firstElementChild
      if (!row) {
        return
      }
      rows.appendChild(row)
      initColorPickers(row)

      const first = row.querySelector('input:not([type="hidden"]), select, textarea')
      if (first) {
        first.focus()
      }
      announce(repeater, 'add', row)
    }

    container.addEventListener('click', (event) => {
      const repeater = event.target.closest('.FieldType_repeater')
      if (!repeater) {
        return
      }

      if (event.target.closest('[data-add]')) {
        event.preventDefault()
        addRow(repeater)
        return
      }

      const row = event.target.closest('.FieldType_repeater__row')
      if (!row) {
        return
      }

      const toggle = event.target.closest('.FieldType_repeater__toggle')
      if (toggle) {
        event.preventDefault()
        const expanded = toggle.getAttribute('aria-expanded') !== 'false'
        toggle.setAttribute('aria-expanded', String(!expanded))
        const fields = row.querySelector('.FieldType_repeater__fields')
        if (fields) {
          fields.hidden = expanded
        }
        return
      }

      const move = event.target.closest('[data-move]')
      if (move) {
        event.preventDefault()
        const sibling = move.dataset.move === 'up' ? row.previousElementSibling : row.nextElementSibling
        if (!sibling) {
          return
        }
        if (move.dataset.move === 'up') {
          sibling.before(row)
        } else {
          sibling.after(row)
        }
        // At the top or bottom this button is hidden; keep focus in the row.
        const focusTarget = move.offsetParent !== null ? move : row.querySelector('.FieldType_repeater__toggle')
        if (focusTarget) {
          focusTarget.focus()
        }
        announce(repeater, 'move', row)
        return
      }

      if (event.target.closest('[data-remove]')) {
        event.preventDefault()
        const next = row.nextElementSibling || row.previousElementSibling
        row.remove()
        const focusTarget = next
          ? next.querySelector('.FieldType_repeater__toggle')
          : repeater.querySelector('[data-add]')
        if (focusTarget) {
          focusTarget.focus()
        }
        announce(repeater, 'remove', row)
      }
    })

    container.addEventListener('input', (event) => {
      const row = event.target.closest('.FieldType_repeater__row')
      if (row) {
        updateTitle(row)
      }
    })
  }

  function init () {
    initTabs()
    initTextArrays()
    initRepeaters()
    initColorPickers(container)
  }

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', init)
  } else {
    init()
  }
}())
