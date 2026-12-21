/* global wp */
/**
 * "Browse media" button for file and image fields.
 * Opens the WordPress media modal, writes the chosen file's URL to the field and updates its preview.
 * Labels and the library filter come from the button's data attributes (set and translated in PHP).
 */
(function () {
  'use strict'

  // One media modal per button, created on first use.
  const frames = new WeakMap()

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
      button.dataset.attachmentId = String(attachment.id)
      input.value = attachment.url
      // Let other scripts (and "unsaved changes" checks) know the value changed.
      input.dispatchEvent(new Event('input', { bubbles: true }))
      input.dispatchEvent(new Event('change', { bubbles: true }))
      updatePreview(input, attachment)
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
    const button = event.target.closest('button.wpMediaUploader')
    if (!button || typeof wp === 'undefined' || typeof wp.media !== 'function') {
      return
    }
    event.preventDefault()

    const field = button.closest('.FieldType_file')
    const input = field ? field.querySelector('input') : null
    if (!input) {
      return
    }

    if (!frames.has(button)) {
      frames.set(button, createFrame(button, input))
    }
    frames.get(button).open()
  })

  // A URL typed into the field no longer matches the remembered attachment.
  document.addEventListener('input', (event) => {
    if (!event.isTrusted || !event.target.closest('.FieldType_file')) {
      return
    }
    const button = event.target.closest('.FieldType_file').querySelector('button.wpMediaUploader')
    if (button) {
      button.dataset.attachmentId = '0'
    }
  })
}())
