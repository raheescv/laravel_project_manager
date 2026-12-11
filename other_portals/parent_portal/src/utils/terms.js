/**
 * The school's terms (sanitised HTML from the API) as sections the portal can lay
 * out in its own style, however they were typed into Settings: real headings and
 * lists, or text pasted from Word ("3. Meal pre-orders", "• Some rule").
 *
 *   [{ num: '3', title: 'Meal pre-orders', blocks: [
 *     { type: 'sub', num: '5.1', text: 'Meal Order Cancellation' },
 *     { type: 'list', items: ['…', '…'] },
 *     { type: 'p', text: '…' },
 *   ] }]
 *
 * Only text is taken from the HTML, so none of it is rendered as markup.
 */
const SECTION = /^(\d+)\.?\s+(.{2,80})$/
const SUB = /^(\d+\.\d+)\.?\s+(.{2,80})$/
const BULLET = /^[•●▪◦‣\-–*]\s*/
const CONTAINERS = ['ul', 'ol', 'table', 'thead', 'tbody', 'tfoot', 'tr']
const BLOCKS = ['p', 'div', 'blockquote', 'li', 'td', 'th', 'h1', 'h2', 'h3', 'h4', 'h5', 'h6']
const BLOCK_SELECTOR = [...CONTAINERS, ...BLOCKS].join(',')

const clean = (text) => text.replace(/ /g, ' ').replace(/\s+/g, ' ').trim()

/** Every line of text in document order: a block's text, split at its line breaks. */
function lines(html) {
  const doc = new DOMParser().parseFromString(`<div>${html}</div>`, 'text/html')
  const out = []

  const pushLines = (element, kind) => {
    element.innerHTML.split(/<br\s*\/?>/i).forEach((part) => {
      const text = clean(new DOMParser().parseFromString(part, 'text/html').body.textContent || '')
      if (text) out.push({ text, kind })
    })
  }

  const walk = (node) => {
    let run = null
    const flush = () => {
      if (run) pushLines(run, 'text')
      run = null
    }
    for (const child of node.childNodes) {
      const tag = child.nodeType === Node.ELEMENT_NODE ? child.tagName.toLowerCase() : null
      if (tag && (CONTAINERS.includes(tag) || (BLOCKS.includes(tag) && child.querySelector(BLOCK_SELECTOR)))) {
        flush()
        walk(child)
      } else if (tag && BLOCKS.includes(tag)) {
        flush()
        pushLines(child, tag === 'li' ? 'li' : /^h[1-6]$/.test(tag) ? 'heading' : 'text')
      } else if (tag || child.nodeType === Node.TEXT_NODE) {
        // Loose text and inline tags (strong, span, a…) between blocks form one paragraph.
        run ??= doc.createElement('div')
        run.appendChild(child.cloneNode(true))
      }
    }
    flush()
  }

  walk(doc.body.firstChild)
  return out
}

export function structureTerms(html) {
  const sections = []
  let section = { num: '', title: '', blocks: [] }
  const add = (block) => {
    const last = section.blocks[section.blocks.length - 1]
    if (block.type === 'li') {
      if (last?.type === 'list') last.items.push(block.text)
      else section.blocks.push({ type: 'list', items: [block.text] })
      return
    }
    section.blocks.push(block)
  }

  for (const line of lines(html || '')) {
    const sub = line.kind !== 'li' && line.text.match(SUB)
    const top = line.kind !== 'li' && line.text.match(SECTION)
    if (sub) {
      add({ type: 'sub', num: sub[1], text: sub[2] })
    } else if (top) {
      if (section.title || section.blocks.length) sections.push(section)
      section = { num: top[1], title: top[2], blocks: [] }
    } else if (line.kind === 'li' || BULLET.test(line.text)) {
      add({ type: 'li', text: line.text.replace(BULLET, '') })
    } else if (line.kind === 'heading' && !section.title && !section.blocks.length) {
      section.title = line.text
    } else {
      add({ type: 'p', text: line.text })
    }
  }
  if (section.title || section.blocks.length) sections.push(section)
  return sections
}

/** A short fingerprint of the terms' text, so a sign-in's agreement is tied to the terms it saw. */
export function termsFingerprint(text) {
  let hash = 5381
  for (let i = 0; i < text.length; i++) hash = ((hash << 5) + hash + text.charCodeAt(i)) | 0
  return (hash >>> 0).toString(36)
}
