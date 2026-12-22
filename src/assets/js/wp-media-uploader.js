/* global wp */
/**
 * "Browse media" and "Remove" buttons for file and image fields.
 * Browse opens the WordPress media modal, writes the chosen file's URL to the field and updates its preview.
 * Remove empties the field. The preview only shows while the field has the URL it's for.
 * Labels and the library filter come from the button's data attributes (set and translated in PHP).
 */
(function () {
  'use strict'

  // One media modal per button, created on first use.
  const frames = new WeakMap()
  // The file each input's preview is for: its URL and attachment ID.
  const files = new WeakMap()

  /**
   * The input and buttons of a file field.
   *
   * @param {Element} element Any element inside the field.
   * @returns {?{input: HTMLInputElement, browse: HTMLButtonElement, remove: ?HTMLButtonElement}}
   */
  function getField (element) {
    const field = element.closest('.FieldType_file')
    const input = field ? field.querySelector('input') : null
    const browse = field ? field.querySelector('button.wpMediaUploader') : null

    return input && browse ? { input, browse, remove: field.querySelector('button.wpMediaRemove') } : null
  }

  /**
   * Match the preview, the pre-selected attachment and the Remove button to the field's value. Emptying the field or
   * typing another URL hides the preview; going back to the previewed URL (undo) shows it again.
   *
   * @param {{input: HTMLInputElement, browse: HTMLButtonElement, remove: ?HTMLButtonElement}} field
   */
  function syncField ({ input, browse, remove }) {
    if (!files.has(input)) {
      files.set(input, { url: input.defaultValue, id: browse.dataset.attachmentId || '0' })
    }

    const file = files.get(input)
    const matches = input.value !== '' && input.value === file.url
    browse.dataset.attachmentId = matches ? file.id : '0'

    const preview = document.getElementById(input.id + '_preview')
    if (preview) {
      preview.hidden = !matches
    }
    if (remove) {
      remove.hidden = input.value === ''
    }
  }

  /**
   * Set the field's value and let other scripts (and "unsaved changes" checks) know. The "input" event syncs the field.
   *
   * @param {HTMLInputElement} input
   * @param {string} value
   */
  function setValue (input, value) {
    input.value = value
    input.dispatchEvent(new Event('input', { bubbles: true }))
    input.dispatchEvent(new Event('change', { bubbles: true }))
  }

  /**
   * Show the chosen image under the field, or remove the preview for other files.
   *
   * @param {HTMLInputElement} input
   * @param {object} attachment
   */
  function updatePreview (input, attachment) {
    const previewId = input.id + '_preview'
    let preview = document.getElementById(previewId)

    if (attachment.type !== 'image') {
      if (preview) {
        preview.remove()
      }
      return
    }

    if (!preview) {
      preview = document.createElement('div')
      preview.id = previewId
      preview.className = 'FieldType__file_preview'
      // Where PHP renders it: after the field (and its description), in the same cell.
      input.closest('.FieldType_file').parentElement.appendChild(preview)
    }

    const image = document.createElement('img')
    image.src = attachment.sizes && attachment.sizes.medium ? attachment.sizes.medium.url : attachment.url
    image.alt = attachment.alt || ''
    const wrapper = document.createElement('div')
    wrapper.className = 'FieldType__file_image'
    wrapper.appendChild(image)
    preview.replaceChildren(wrapper)
  }

  /**
   * Create the media modal for a button.
   *
   * @param {HTMLButtonElement} button
   * @param {HTMLInputElement} input
   * @returns {object} The wp.media frame.
   */
  function createFrame (button, input) {
    const options = {
      title: button.dataset.title || '',
      button: { text: button.dataset.button || '' },
      multiple: false
    }
    if (button.dataset.library) {
      options.library = { type: button.dataset.library }
    }

    const frame = wp.media(options)

    frame.on('select', () => {
      const attachment = frame.state().get('selection').first().toJSON()
      files.set(input, { url: attachment.url, id: String(attachment.id) })
      updatePreview(input, attachment)
      setValue(input, attachment.url)
    })

    // Pre-select the current file when the modal opens.
    frame.on('open', () => {
      const id = parseInt(button.dataset.attachmentId, 10)
      const selection = frame.state().get('selection')
      if (id > 0) {
        const attachment = wp.media.attachment(id)
        attachment.fetch()
        selection.reset([attachment])
      } else {
        selection.reset([])
      }
    })

    return frame
  }

  document.addEventListener('click', (event) => {
    const button = event.target.closest('button.wpMediaUploader, button.wpMediaRemove')
    const field = button ? getField(button) : null
    if (!field) {
      return
    }

    if (button === field.remove) {
      event.preventDefault()
      setValue(field.input, '')
      // The Remove button is hidden now; keep focus in the field.
      field.browse.focus()
      return
    }

    if (typeof wp === 'undefined' || typeof wp.media !== 'function') {
      return
    }
    event.preventDefault()

    if (!frames.has(button)) {
      frames.set(button, createFrame(button, field.input))
    }
    frames.get(button).open()
  })

  document.addEventListener('input', (event) => {
    const field = getField(event.target)
    if (field && event.target === field.input) {
      syncField(field)
    }
  })
}())
