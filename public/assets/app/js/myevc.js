/* MY EVC — comportements communs : thème, notifications « toast », retour en haut de la barre. */
window.evcProjectEditor = (wire, field = 'p.brief') => ({
  editing: true,
  count: 0,
  init() {
    this.$nextTick(() => {
      this.$refs.body.innerHTML = field.split('.').reduce((value, key) => value?.[key], wire) || '';
      this.count = (this.$refs.body.textContent || '').trim().length;
    });
  },
  sync() {
    wire.$set(field, this.$refs.body.innerHTML, false);
    this.count = (this.$refs.body.textContent || '').trim().length;
  },
  format(command, value = null) {
    this.$refs.body.focus();
    const selection = window.getSelection();
    if (!selection.anchorNode || !this.$refs.body.contains(selection.anchorNode)) return;
    document.execCommand(command, false, value);
    this.sync();
  },
  paste(event) {
    event.preventDefault();
    if (!this.editing) return;
    document.execCommand('insertText', false, event.clipboardData?.getData('text/plain') || '');
    this.sync();
  },
  link() {
    const selection = window.getSelection();
    const range = selection.rangeCount ? selection.getRangeAt(0).cloneRange() : null;
    const value = window.prompt('Adresse du lien (https://… ou mailto:…)');
    if (!value) return;
    let url;
    try { url = new URL(value.trim()); } catch (_) { window.alert('Saisissez une adresse complète valide.'); return; }
    if (!['https:', 'http:', 'mailto:'].includes(url.protocol)) { window.alert('Ce type de lien n’est pas autorisé.'); return; }
    if (range) {
      this.$refs.body.focus();
      selection.removeAllRanges();
      selection.addRange(range);
    }
    this.format('createLink', url.href);
  },
});

/* Éditeur des consignes de projet : fiche à rubriques, collage mis en forme, historique et fichiers joints. */
window.evcBriefEditor = (wire, options) => {
  const field = options.field || 'p.brief';
  const SECTIONS = {'PROBLÉMATIQUE': 'problematique', 'TEXTES FOURNIS': 'textes-fournis', 'ACCROCHE': 'accroche'};
  const escape = text => text.replace(/[&<>"]/g, c => ({'&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;'})[c]);
  const visible = text => (text || '').replace(/[\s ​-‍﻿]+/g, ' ').trim();
  const isInline = node => node.nodeType === 3 || (node.nodeType === 1 && !/^(p|div|h2|h3|ul|ol|blockquote|table|details|hr)$/.test(node.localName));
  const safeUrl = value => {
    try { const url = new URL(value); return ['https:', 'http:', 'mailto:'].includes(url.protocol) ? url.href : ''; } catch (_) { return ''; }
  };
  // Historique propre à l'éditeur : l'annulation du navigateur ignore les rubriques déplacées ou supprimées.
  const uploaded = new Map();
  let body, history = [], position = -1, timer, savedRange, currentRow = null, queue = Promise.resolve();
  const abort = new AbortController();

  /* Contenu collé (Word, Google Docs, page web) ramené aux seules balises admises par la fiche. */
  const cleanPaste = html => {
    const doc = new DOMParser().parseFromString(html, 'text/html');
    doc.querySelectorAll('script,style,meta,link,title,iframe,object,svg,img').forEach(el => el.remove());
    const lists = [];
    doc.querySelectorAll('p[style*="mso-list"]').forEach(p => {
      const marker = [...p.querySelectorAll('span')].find(s => /mso-list:\s*ignore/i.test(s.getAttribute('style') || ''));
      const tag = /^\s*(\d|[a-z][.)])/i.test(marker?.textContent || '') ? 'ol' : 'ul';
      marker?.remove();
      let list = p.previousElementSibling;
      if (!lists.includes(list) || list.localName !== tag) { list = doc.createElement(tag); lists.push(list); p.before(list); }
      const item = doc.createElement('li'); item.append(...p.childNodes); list.append(item); p.remove();
    });
    const walk = node => [...node.childNodes].map(child => {
      if (child.nodeType === 3) return escape(child.data.replace(/[\s ]+/g, ' '));
      if (child.nodeType !== 1) return '';
      const inner = walk(child);
      const tag = child.localName;
      if (tag === 'br') return '<br>';
      if (!visible(child.textContent)) return inner.includes('<br>') ? '' : (visible(inner) ? inner : ' ');
      if (/^h[12]$/.test(tag)) return `<h2>${inner}</h2>`;
      if (/^h[3-6]$/.test(tag)) return `<h3>${inner}</h3>`;
      if (['ul', 'ol', 'blockquote'].includes(tag)) return `<${tag}>${inner}</${tag}>`;
      if (tag === 'li') return `<li>${inner.replace(/<\/p>\s*<p>/g, '<br>').replace(/<\/?p>/g, '')}</li>`;
      if (['p', 'div', 'td', 'th', 'section', 'article', 'dt', 'dd', 'pre', 'caption'].includes(tag)) return /<(p|h2|h3|ul|ol|blockquote)>/.test(inner) ? inner : `<p>${inner.trim()}</p>`;
      if (/<(p|h2|h3|ul|ol|li|blockquote)>/.test(inner)) return inner;
      if (tag === 'a') { const url = safeUrl(child.getAttribute('href') || ''); return url ? `<a href="${escape(url)}">${inner}</a>` : inner; }
      const weight = child.style.fontWeight;
      let out = inner;
      if (weight ? (weight === 'bold' || +weight >= 600) : ['b', 'strong'].includes(tag)) out = `<strong>${out}</strong>`;
      if (child.style.fontStyle ? child.style.fontStyle === 'italic' : ['i', 'em'].includes(tag)) out = `<em>${out}</em>`;
      if (tag === 'u' || /underline/.test(child.style.textDecoration)) out = `<u>${out}</u>`;
      return out;
    }).join('');
    const result = walk(doc.body).trim();
    const single = result.match(/^<p>((?:(?!<\/?p>)[\s\S])*)<\/p>$/);
    return single ? single[1] : result;
  };

  return {
    editing: true, dirty: false, saving: false, dropping: false, zone: false,
    count: 0, rows: 0, filled: 0, canUndo: false, canRedo: false,
    active: {block: '', bold: false, italic: false, underline: false, ul: false, ol: false, link: false},
    menu: false, available: [], row: false, rowTop: 0,
    linking: false, linkUrl: '', linkError: '',
    upload: null, pending: 0, refused: [], refusedImages: [],

    body: () => body,
    fitTitle() { const el = this.$refs.title; if (el) { el.style.height = 'auto'; el.style.height = el.scrollHeight + 'px'; } },

    get sheetCode() { return (wire.p?.title || '').match(/^((?:[A-Z]{2,5}-[0-9]{2,})|(?:PM-[A-C]))/)?.[1] || 'PROJET'; },
    get sheetTitle() {
      return (wire.p?.title || '').replace(/^((?:[A-Z]{2,5}-[0-9]{2,})|(?:PM-[A-C]))\s*(?:[—–-]\s*)?/, '').trim() || 'Nouveau projet';
    },

    init() {
      const on = (target, name, fn) => target.addEventListener(name, fn, {signal: abort.signal});
      on(document, 'selectionchange', () => this.track());
      on(window, 'resize', () => this.placeRow());
      on(window, 'beforeunload', e => { if (this.dirty) { e.preventDefault(); e.returnValue = ''; } });
      on(document, 'livewire:navigate', e => {
        if (this.dirty && !e.defaultPrevented && !e.evcAccepte && !(e.evcAccepte = window.confirm((options.subject || 'Ce projet') + ' contient des modifications non enregistrées. Quitter la page ?'))) e.preventDefault();
      });
      this.$nextTick(() => {
        body = this.$refs.body;
        document.execCommand('defaultParagraphSeparator', false, 'p');
        document.execCommand('styleWithCSS', false, false);
        body.innerHTML = field.split('.').reduce((value, key) => value?.[key], wire) || '<p><br></p>';
        this.refresh();
        this.record();
      });
    },
    destroy() { clearTimeout(timer); abort.abort(); },

    /* ---- Contenu ---- */
    refresh() {
      const rows = [...body.querySelectorAll('tr')].filter(tr => tr.querySelector('td'));
      let filled = 0;
      rows.forEach(tr => {
        const cell = tr.querySelector('td');
        const empty = !visible(cell.textContent) && !cell.querySelector('li,h2,h3,blockquote,img');
        const label = visible(tr.querySelector('th')?.textContent).toUpperCase();
        tr.classList.toggle('is-empty', empty);
        const hint = options.hints[label] || 'Rédigez cette rubrique…';
        if (cell.dataset.hint !== hint) cell.dataset.hint = hint;
        if (!empty) filled++;
      });
      const copy = body.cloneNode(true);
      copy.querySelectorAll('th').forEach(th => th.remove());
      copy.querySelectorAll('p,div,h2,h3,li,td,br,summary').forEach(el => el.after(' '));
      this.count = visible(copy.textContent).length;
      body.classList.toggle('is-blank', !visible(body.textContent) && !body.querySelector('table,li,h2,h3,blockquote,img,hr'));
      this.rows = rows.length; this.filled = filled;
      this.placeRow();
    },
    sync() {
      // Copie dans un document inerte : les adresses provisoires des images n'y déclenchent aucun chargement.
      const copy = document.implementation.createHTMLDocument('').importNode(body, true);
      copy.querySelectorAll('[class],[style],[data-hint]').forEach(el => ['class', 'style', 'data-hint'].forEach(a => el.removeAttribute(a)));
      copy.querySelectorAll('span,font').forEach(el => el.replaceWith(...el.childNodes));
      copy.normalize();
      copy.querySelectorAll('img[data-local]').forEach(img => {
        const name = uploaded.get(img.dataset.local);
        if (!name) { img.remove(); return; }
        img.setAttribute('src', options.tempImage + encodeURIComponent(name));
        img.removeAttribute('data-local');
      });
      wire.$set(field, copy.innerHTML, false);
    },
    changed() { this.dirty = true; this.refresh(); this.sync(); },
    typed() {
      if (!body.firstElementChild && !visible(body.textContent)) { body.innerHTML = '<p><br></p>'; window.getSelection().collapse(body.firstChild, 0); }
      this.changed();
      clearTimeout(timer);
      timer = setTimeout(() => this.record(), 350);
    },

    /* ---- Historique ---- */
    record() {
      clearTimeout(timer); timer = null;
      const html = body.innerHTML;
      if (history[position]?.html === html) return;
      history = history.slice(Math.max(0, position - 98), position + 1);
      history.push({html, caret: this.caret()});
      position = history.length - 1;
      this.historyState();
    },
    historyState() { this.canUndo = position > 0; this.canRedo = position < history.length - 1; },
    caret() {
      const selection = window.getSelection();
      if (!selection.rangeCount || !body.contains(selection.focusNode)) return null;
      const path = [];
      for (let node = selection.focusNode; node !== body; node = node.parentNode) path.unshift([...node.parentNode.childNodes].indexOf(node));
      return {path, offset: selection.focusOffset};
    },
    restore(step) {
      if (timer) this.record();
      if (!history[position + step]) return;
      const caret = step < 0 ? (history[position + step].caret || history[position].caret) : history[position + step].caret;
      position += step;
      currentRow = null;
      body.innerHTML = history[position].html;
      let node = body;
      (caret?.path || []).every(i => node.childNodes[i] ? (node = node.childNodes[i]) : false);
      body.focus();
      const length = node.nodeType === 3 ? node.length : node.childNodes.length;
      window.getSelection().collapse(node, Math.min(caret?.offset || 0, length));
      this.historyState();
      this.changed();
      this.track();
    },
    undo() { this.restore(-1); },
    redo() { this.restore(1); },

    /* ---- Sélection et mise en forme ---- */
    cell(tag = 'td,th') {
      const node = window.getSelection().anchorNode;
      const el = node?.nodeType === 1 ? node : node?.parentElement;
      return el && body?.contains(el) ? el.closest(tag) : null;
    },
    track() {
      const node = window.getSelection().anchorNode;
      if (!body || !node || !body.contains(node) || !this.editing) return;
      currentRow = this.cell('tr');
      const state = name => { try { return document.queryCommandState(name); } catch (_) { return false; } };
      const el = node.nodeType === 1 ? node : node.parentElement;
      const block = el.closest('h2,h3,blockquote,p');
      this.active = {
        block: block && body.contains(block) ? block.localName : '', bold: state('bold'), italic: state('italic'), underline: state('underline'),
        ul: state('insertUnorderedList'), ol: state('insertOrderedList'), link: !!this.cell('a'),
      };
      this.placeRow();
    },
    placeRow() {
      if (currentRow && !body.contains(currentRow)) currentRow = null;
      this.row = !!currentRow;
      if (currentRow) this.rowTop = currentRow.getBoundingClientRect().top - this.$refs.canvas.getBoundingClientRect().top;
    },
    format(command, value = null) {
      const selection = window.getSelection();
      if (!selection.anchorNode || !body.contains(selection.anchorNode)) { this.focusCell(body.querySelector('td') || body); }
      if (this.cell('th')) return;
      this.tidy();
      const quote = command === 'formatBlock' && this.cell('blockquote');
      if (quote) this.keepCaret(() => quote.replaceWith(...quote.childNodes));
      this.tidy();
      // Listes, titres, citations : le texte ne change pas, mais le navigateur peut ramener le curseur au début ; on le remet où il était.
      const caret = window.getSelection(), bloc = /^(insert\w*List|formatBlock)$/.test(command), place = bloc && caret.isCollapsed ? this.textOffset(caret) : -1;
      const list = this.cell('ul,ol'), title = this.cell('h2,h3');
      const back = () => { this.tidy(); if (place >= 0) this.toOffset(place); };
      // Un titre dans une liste, ou l'inverse, donnerait des balises imbriquées : on repart d'un paragraphe.
      if (command === 'formatBlock' && list && /^h[23]$/.test(value)) { document.execCommand(list.localName === 'ol' ? 'insertOrderedList' : 'insertUnorderedList'); back(); }
      if (bloc && command !== 'formatBlock' && title) { document.execCommand('formatBlock', false, 'p'); back(); }
      document.execCommand(command, false, value);
      back();
      this.changed(); this.record(); this.track();
    },
    /* Position du curseur comptée en caractères depuis le début du texte : elle survit aux changements de balises. */
    textOffset({anchorNode, anchorOffset}) {
      const range = document.createRange();
      range.setStart(body, 0); range.setEnd(anchorNode, anchorOffset);
      return range.toString().length;
    },
    toOffset(offset) {
      if (!offset || this.textOffset(window.getSelection()) === offset) return;
      const walker = document.createTreeWalker(body, NodeFilter.SHOW_TEXT);
      for (let node = walker.nextNode(); node; node = walker.nextNode()) {
        if (offset <= node.length) { window.getSelection().collapse(node, offset); return; }
        offset -= node.length;
      }
    },
    keepCaret(change) {
      const {anchorNode, anchorOffset, focusNode, focusOffset} = window.getSelection();
      change();
      if (body.contains(anchorNode) && body.contains(focusNode)) window.getSelection().setBaseAndExtent(anchorNode, anchorOffset, focusNode, focusOffset);
    },
    /* Les commandes du navigateur laissent des listes ou des tableaux dans un paragraphe, et du texte nu dans les cellules. */
    tidy() {
      const nested = [...body.querySelectorAll('p > ul, p > ol, p > table, p > p, p > h2, p > h3, p > blockquote')].map(el => el.parentNode);
      const loose = [body, ...body.querySelectorAll('td')].filter(td => [...td.childNodes].some(n => isInline(n) && visible(n.textContent)));
      if (!nested.length && !loose.length) return;
      this.keepCaret(() => {
        new Set(nested).forEach(p => p.replaceWith(...p.childNodes));
        loose.forEach(td => {
          let p = null;
          [...td.childNodes].forEach(node => {
            if (!isInline(node)) { p = null; return; }
            if (!p) { if (node.nodeType === 3 && !visible(node.data)) return; p = document.createElement('p'); node.before(p); }
            p.append(node);
          });
        });
      });
    },
    clearFormat() {
      this.format('removeFormat');
      this.format('unlink');
      if (!this.active.ul && !this.active.ol) this.format('formatBlock', 'p');
    },
    focusCell(el) {
      body.focus();
      const range = document.createRange();
      let target = el;
      while (target.lastElementChild && !['br', 'img'].includes(target.lastElementChild.localName)) target = target.lastElementChild;
      range.selectNodeContents(target);
      range.collapse(!visible(target.textContent));
      const selection = window.getSelection();
      selection.removeAllRanges(); selection.addRange(range);
    },
    keys(event) {
      const key = event.key.toLowerCase();
      if ((event.ctrlKey || event.metaKey) && !event.altKey) {
        if (key === 'z') { event.preventDefault(); event.shiftKey ? this.redo() : this.undo(); }
        if (key === 'y') { event.preventDefault(); this.redo(); }
        if (key === 'k') { event.preventDefault(); this.openLink(); }
        return;
      }
      const cell = this.cell();
      if (!this.editing || !cell) return;
      const cells = [...body.querySelectorAll('td')];
      const index = cells.indexOf(cell.closest('tr').querySelector('td'));
      if (event.key === 'Tab') {
        // Première et dernière rubriques : la tabulation sort normalement de l'éditeur.
        const next = cell.localName === 'th' && !event.shiftKey ? cells[index] : cells[index + (event.shiftKey ? -1 : 1)];
        if (next) { event.preventDefault(); this.focusCell(next); next.scrollIntoView({block: 'nearest'}); }
      } else if (event.key === 'Enter' && cell.localName === 'th') {
        event.preventDefault(); if (cells[index]) this.focusCell(cells[index]);
      }
    },
    beforeInput(event) {
      if (event.inputType === 'historyUndo') { event.preventDefault(); this.undo(); }
      if (event.inputType === 'historyRedo') { event.preventDefault(); this.redo(); }
    },
    paste(event) {
      event.preventDefault();
      if (!this.editing) return;
      const data = event.clipboardData;
      const html = data.getData('text/html'), text = data.getData('text/plain');
      if (!html && !text) { if (data.files.length) this.addMixed(data.files); return; }
      const clean = html && !this.cell('th') ? cleanPaste(html) : '';
      if (clean) document.execCommand('insertHTML', false, clean);
      else document.execCommand('insertText', false, this.cell('th') ? visible(text) : text);
      this.changed(); this.record();
    },
    preview() { this.menu = false; this.closeLink(); this.refresh(); this.editing = false; },

    /* ---- Liens ---- */
    openLink() {
      const selection = window.getSelection();
      if (!selection.rangeCount || !body.contains(selection.anchorNode)) this.focusCell(body.querySelector('td') || body);
      savedRange = window.getSelection().getRangeAt(0).cloneRange();
      this.menu = false; this.linkError = '';
      this.linkUrl = (this.cell('a')?.getAttribute('href') || '').replace(/^mailto:/, '');
      this.linking = true;
      this.$nextTick(() => this.$refs.link.focus());
    },
    closeLink() { this.linking = false; this.linkError = ''; },
    backToText() {
      body.focus();
      const selection = window.getSelection();
      selection.removeAllRanges(); selection.addRange(savedRange);
      const link = this.cell('a');
      if (link && selection.isCollapsed) selection.selectAllChildren(link);
    },
    applyLink() {
      const value = this.linkUrl.trim();
      const url = /^[^\s@/:]+@[^\s@/]+\.[^\s@/]+$/.test(value) ? 'mailto:' + value : safeUrl(/^[a-z][a-z0-9+.-]*:/i.test(value) ? value : 'https://' + value);
      if (!value || !url || (!url.startsWith('mailto:') && !/\./.test(new URL(url).hostname))) { this.linkError = 'Saisissez une adresse complète, par exemple https://www.behance.net.'; return; }
      this.backToText();
      if (window.getSelection().isCollapsed) document.execCommand('insertHTML', false, `<a href="${escape(url)}">${escape(value)}</a>&nbsp;`);
      else document.execCommand('createLink', false, url);
      this.closeLink(); this.changed(); this.record();
    },
    removeLink() { this.backToText(); this.closeLink(); this.format('unlink'); },

    /* ---- Rubriques ---- */
    toggleMenu() {
      const used = [...body.querySelectorAll('th')].map(th => visible(th.textContent).toUpperCase());
      this.available = Object.keys(options.hints).filter(label => !used.includes(label));
      this.closeLink();
      this.menu = !this.menu;
    },
    addRow(label) {
      const tr = document.createElement('tr');
      tr.dataset.section = SECTIONS[label] || 'rubrique';
      tr.innerHTML = `<th scope="row">${escape(label || 'Nouvelle rubrique')}</th><td><p><br></p></td>`;
      if (currentRow && body.contains(currentRow)) currentRow.after(tr);
      else {
        let target = body.querySelector('tbody');
        if (!target) { const table = document.createElement('table'); target = table.createTBody(); body.append(table); }
        target.append(tr);
      }
      this.menu = false;
      currentRow = tr;
      if (label) this.focusCell(tr.querySelector('td'));
      else { body.focus(); window.getSelection().selectAllChildren(tr.querySelector('th')); }
      tr.scrollIntoView({block: 'nearest'});
      this.changed(); this.record();
    },
    moveRow(step) {
      const other = step < 0 ? currentRow?.previousElementSibling : currentRow?.nextElementSibling;
      if (!other) return;
      const row = currentRow, cell = this.cell('th') || row.querySelector('td');
      step < 0 ? other.before(row) : other.after(row);
      this.focusCell(cell);
      this.changed(); this.record();
    },
    removeRow() {
      if (!currentRow) return;
      const next = currentRow.nextElementSibling || currentRow.previousElementSibling;
      const table = currentRow.closest('table');
      currentRow.remove(); currentRow = null;
      if (next) this.focusCell(next.querySelector('td') || next);
      else table.remove();
      this.changed(); this.record();
    },

    /* ---- Fichiers joints ---- */
    dragOver(event) {
      if (![...event.dataTransfer.types].includes('Files')) return;
      event.preventDefault(); this.dropping = true;
    },
    drop(event) {
      this.dropping = false;
      const files = event.dataTransfer.files;
      if (!files.length || !this.editing) return;
      const range = document.caretRangeFromPoint?.(event.clientX, event.clientY);
      if (range && body.contains(range.startContainer)) { body.focus(); window.getSelection().removeAllRanges(); window.getSelection().addRange(range); }
      this.addMixed(files);
    },
    /* Dans le texte : les images s'affichent, les autres fichiers deviennent des pièces jointes. */
    addMixed(list) {
      const isImage = file => options.images.includes(file.name.split('.').pop().toLowerCase());
      const images = [...list].filter(isImage), others = [...list].filter(file => !isImage(file));
      if (images.length) this.addImages(images);
      if (others.length) this.addFiles(others);
    },
    pickImage() {
      const selection = window.getSelection();
      if (!selection.rangeCount || !body.contains(selection.anchorNode)) this.focusCell(body.querySelector('td') || body);
      this.$refs.imagePicker.click();
    },
    addImages(list) {
      this.refusedImages = [];
      [...list].forEach(file => {
        if (!options.images.includes(file.name.split('.').pop().toLowerCase())) { this.refusedImages.push(`« ${file.name} » : utilisez une image JPG, PNG, WebP ou GIF.`); return; }
        if (file.size > options.imageMaxMb * 1048576) { this.refusedImages.push(`« ${file.name} » dépasse ${options.imageMaxMb} Mo : joignez-la plutôt en pièce jointe.`); return; }
        const id = 'i' + Math.random().toString(36).slice(2);
        this.placeImage(id, file);
        this.enqueue(file, 'nouvellesImages', names => { uploaded.set(id, names[0]); this.sync(); }, () => {
          body.querySelector(`img[data-local="${id}"]`)?.remove(); this.changed();
        });
      });
    },
    placeImage(id, file) {
      const img = document.createElement('img'), image = document.createElement('p');
      img.src = URL.createObjectURL(file); img.alt = options.blankAlt ? '' : file.name.replace(/\.[^.]+$/, ''); img.dataset.local = id;
      image.append(img);
      this.placeBlock(image);
    },
    /* Pose un élément sous le paragraphe courant (ou à sa place s'il est vide) et garde une ligne pour continuer. */
    placeBlock(image) {
      const selection = window.getSelection();
      if (!selection.rangeCount || !body.contains(selection.anchorNode) || this.cell('th')) this.focusCell(body.querySelector('td') || body);
      this.tidy();
      const after = document.createElement('p');
      after.innerHTML = '<br>';
      const home = this.cell('td') || body;
      let block = window.getSelection().anchorNode;
      while (block !== home && block.parentNode !== home) block = block.parentNode;
      if (block === home) home.append(image);
      else if (block.localName === 'p' && !visible(block.textContent) && !block.querySelector('img')) block.replaceWith(image);
      else block.after(image);
      if (!image.nextElementSibling) image.after(after);
      window.getSelection().collapse(image.nextElementSibling, 0);
      this.changed(); this.record(); this.track();
    },
    enqueue(file, property, done = () => {}, failed = () => {}) {
      this.dirty = true; this.pending++;
      queue = queue.then(() => this.send(file, property, done, failed)).finally(() => { this.pending--; });
    },
    addFiles(list) {
      this.refused = [];
      [...list].forEach(file => {
        const extension = file.name.includes('.') ? file.name.split('.').pop().toLowerCase() : '';
        if (!options.extensions.length) this.refused.push(`« ${file.name} » : seules les images vont dans le texte.`);
        else if (!options.extensions.includes(extension)) this.refused.push(`« ${file.name} » : ce format n’est pas accepté. Placez-le dans un fichier ZIP.`);
        else if (file.size > options.maxMb * 1048576) this.refused.push(`« ${file.name} » dépasse ${options.maxMb} Mo.`);
        else this.enqueue(file, 'nouveaux');
      });
    },
    send(file, property, done, failed) {
      // Un fichier par requête : un envoi refusé par l'hébergeur ne bloque pas les autres.
      this.upload = {name: file.name, progress: 0};
      return new Promise(resolve => {
        const end = () => { this.upload = null; resolve(); };
        wire.uploadMultiple(property, [file], names => { done([].concat(names)); end(); },
          () => { failed(); (property === 'nouveaux' ? this.refused : this.refusedImages).push(`« ${file.name} » n’a pas pu être envoyé. Vérifiez votre connexion et réessayez.`); end(); },
          event => { if (this.upload) this.upload.progress = event.detail.progress; });
      });
    },

    async save(method = 'enregistrer') {
      if (this.saving || this.pending) return;
      this.sync();
      this.saving = true; this.dirty = false;
      let saved = false;
      try { saved = await wire[method](); } catch (_) {}
      if (saved === true) return;
      this.saving = false; this.dirty = true;
      this.$nextTick(() => this.$root.querySelector('.is-invalid,[data-error]')?.scrollIntoView({block: 'center'}));
    },
  };
};

/* Plusieurs éditeurs par page : le bouton d'enregistrement attend la fin de tous les envois d'images. */
window.evcAttendre = (() => {
  const envois = new Map();
  return (el, n) => {
    envois.set(el, n);
    envois.forEach((_, e) => { if (!e.isConnected && e !== el) envois.delete(e); });
    const attente = [...envois.values()].some(v => v > 0);
    document.querySelectorAll('[data-attend-images]').forEach(b => { if (attente || b.dataset.attente) { b.disabled = attente; attente ? b.dataset.attente = 1 : delete b.dataset.attente; } });
  };
})();

/* Éditeur d'article : le moteur ci-dessus, plus la couverture, le brouillon enregistré tout seul et la description des images. */
window.evcArticleEditor = (wire, options) => {
  const base = window.evcBriefEditor(wire, options);
  const {addImages, changed, init, destroy, track, preview} = base;
  let timer, image = null, version = 0;
  const abort = new AbortController();
  /* Photo de téléphone : réduite avant l'envoi, pour une page rapide et un envoi possible en 3G. */
  const shrink = async (file, width) => {
    if (!/^image\/(jpeg|png|webp)$/.test(file.type)) return file;
    try {
      const bitmap = await createImageBitmap(file);
      if (bitmap.width <= width && file.size < 700 * 1024) return file;
      const ratio = Math.min(1, width / bitmap.width), canvas = document.createElement('canvas');
      canvas.width = Math.round(bitmap.width * ratio); canvas.height = Math.round(bitmap.height * ratio);
      const c = canvas.getContext('2d');
      c.fillStyle = '#fff'; c.fillRect(0, 0, canvas.width, canvas.height);
      c.drawImage(bitmap, 0, 0, canvas.width, canvas.height);
      const blob = await new Promise(resolve => canvas.toBlob(resolve, 'image/jpeg', .86));
      return blob && blob.size < file.size ? new File([blob], file.name.replace(/\.[^.]+$/, '') + '.jpg', {type: 'image/jpeg'}) : file;
    } catch (_) { return file; }
  };

  return Object.defineProperties(base, Object.getOwnPropertyDescriptors({
    cover: options.cover, coverBusy: false, coverError: '', coverDrop: false,
    draft: options.draft, autosaving: false, autoFailed: false, savedAt: '',
    words: 0, missingAlt: 0, picture: false, pictureTop: 0, alt: '',

    init() {
      init.call(this);
      document.addEventListener('keydown', e => { if (e.key === 'Escape') this.closePicture(); }, {signal: abort.signal});
      this.$nextTick(() => this.measure());
    },
    destroy() { clearTimeout(timer); abort.abort(); destroy.call(this); },
    get minutes() { return Math.max(1, Math.ceil(this.words / 220)); },
    get late() { return !!wire.n.date && new Date(wire.n.date) > new Date(); },
    get checks() {
      const title = (wire.n.title || '').trim().length, lead = (wire.n.excerpt || '').trim().length;
      return [
        {ok: !!this.cover, need: true, text: 'Image de couverture'},
        {ok: title > 0, need: true, text: title > 70 ? `Titre : ${title} caractères, Google coupe vers 60` : 'Titre', warn: title > 70},
        {ok: lead > 0, need: true, text: lead > 160 ? `Chapeau : ${lead} caractères, Google coupe vers 155` : 'Chapeau', warn: lead > 160},
        {ok: this.count > 0, need: true, text: 'Texte de l’article'},
        ...(this.missingAlt ? [{ok: false, text: this.missingAlt > 1 ? `${this.missingAlt} images sans description` : 'Une image sans description'}] : []),
      ];
    },
    measure() {
      const body = base.body.call(this);
      if (!body) return;
      const copy = body.cloneNode(true);
      copy.querySelectorAll('p,h2,h3,li,br,blockquote').forEach(el => el.after(' '));
      this.words = (copy.textContent.match(/\S+/g) || []).length;
      this.missingAlt = [...body.querySelectorAll('img')].filter(img => !img.alt.trim()).length;
    },
    grow(el) { el.style.height = 'auto'; el.style.height = el.scrollHeight + 'px'; },
    changed() { changed.call(this); this.measure(); this.touch(); },
    touch() {
      this.dirty = true; version++;
      clearTimeout(timer);
      if (this.draft) timer = setTimeout(() => this.keepDraft(true), 3500);
    },
    async keepDraft(auto = false) {
      clearTimeout(timer);
      if (this.saving || !this.draft) return;
      if (this.autosaving || this.pending || this.coverBusy) { timer = setTimeout(() => this.keepDraft(auto), 1500); return; }
      if (auto && !(wire.n.title || '').trim()) return;
      const mine = version;
      this.sync();
      this.autosaving = true;
      let kept = null;
      try { kept = await wire.enregistrerBrouillon(auto); } catch (_) {}
      this.autosaving = false;
      this.autoFailed = !kept?.url;
      if (!kept?.url) return;
      this.savedAt = kept.heure;
      if (mine === version) this.dirty = false; else timer = setTimeout(() => this.keepDraft(true), 1500);
      if (location.href !== kept.url) window.history.replaceState(window.history.state, '', kept.url);
    },
    async publish() {
      clearTimeout(timer);
      if (this.autosaving) { timer = setTimeout(() => this.publish(), 400); return; }
      this.editing = true;
      await this.save('publier');
    },
    async unpublish() {
      if (window.confirm('Retirer cet article du site ? Il repassera en brouillon.')) await this.save('depublier');
    },
    get status() {
      if (this.saving) return 'Enregistrement…';
      if (this.pending || this.coverBusy) return 'Envoi de l’image…';
      if (this.autosaving) return 'Enregistrement du brouillon…';
      if (this.autoFailed) return 'Brouillon non enregistré : vérifiez la connexion.';
      if (this.dirty) return this.draft && !(wire.n.title || '').trim() ? 'Donnez un titre pour garder le brouillon' : 'Modifications non enregistrées';
      return this.savedAt ? `Brouillon enregistré à ${this.savedAt}` : '';
    },

    /* ---- Couverture ---- */
    async setCover(file) {
      this.coverDrop = false; this.coverError = '';
      if (!file) return;
      if (!/^image\/(jpeg|png|webp)$/.test(file.type)) { this.coverError = 'Utilisez une image JPG, PNG ou WebP.'; return; }
      const before = this.cover;
      this.coverBusy = true;
      const light = await shrink(file, 1920);
      if (light.size > 5 * 1048576) { this.coverBusy = false; this.coverError = 'Cette image dépasse 5 Mo.'; return; }
      this.cover = URL.createObjectURL(light);
      const failed = () => { this.coverBusy = false; this.cover = before; this.coverError = 'L’image n’a pas pu être envoyée. Vérifiez votre connexion et réessayez.'; };
      wire.upload('couverture', light, () => { this.coverBusy = false; this.touch(); }, failed);
    },

    /* ---- Images du texte ---- */
    async addImages(list) {
      const files = [...list];
      this.pending++;
      const light = await Promise.all(files.map(file => shrink(file, 1600)));
      this.pending--;
      addImages.call(this, light);
    },
    addRule() {
      const selection = window.getSelection(), body = this.body();
      if (!selection.rangeCount || !body.contains(selection.anchorNode)) this.focusCell(body);
      this.placeBlock(document.createElement('hr'));
    },
    /* Un clic sur une image ouvre sa description, lue par Google et par les lecteurs d'écran. */
    pick(event) {
      const el = event.target.closest('img');
      if (!this.editing || !el) { this.closePicture(); return; }
      image?.classList.remove('is-picked');
      image = el; el.classList.add('is-picked');
      this.alt = el.alt; this.picture = true;
      this.pictureTop = el.getBoundingClientRect().bottom - this.$refs.canvas.getBoundingClientRect().top + 8;
      this.$nextTick(() => this.$refs.alt.focus({preventScroll: true}));
    },
    closePicture() { image?.classList.remove('is-picked'); image = null; this.picture = false; },
    describe() { if (image) { image.alt = this.alt.trim(); this.changed(); this.record(); } this.closePicture(); },
    removePicture() {
      const block = image?.closest('p'); image?.remove(); image = null; this.picture = false;
      if (block && !block.textContent.trim() && !block.querySelector('img')) block.innerHTML = '<br>';
      this.changed(); this.record();
    },
    preview() { this.closePicture(); preview.call(this); window.scrollTo({top: 0}); },
  }));
};

/* Image « Projets en retard » par formation, dessinée dans le navigateur pour être publiée sur WhatsApp. */
window.evcLateImage = data => {
  const W = 1080, M = 64, PER_PAGE = 8, HEAD = 372, FOOT = 190;
  const TITLE = '"Space Grotesk", sans-serif', TEXT = 'Inter, sans-serif';
  const cache = new Map();
  let turn = 0;
  const load = src => {
    if (!src) return Promise.resolve(null);
    if (!cache.has(src)) cache.set(src, new Promise(resolve => {
      const img = new Image();
      img.onload = () => resolve(img); img.onerror = () => resolve(null);
      // Même origine que la page : sinon le navigateur interdit d'enregistrer l'image.
      const url = new URL(src, location.href);
      img.src = url.pathname + url.search;
    }));
    return cache.get(src);
  };
  const fit = (c, text, width) => {
    if (c.measureText(text).width <= width) return text;
    let cut = text;
    while (cut && c.measureText(cut + '…').width > width) cut = cut.slice(0, -1);
    return cut.trimEnd() + '…';
  };
  const wrap = (c, text, width, max) => {
    const lines = [''];
    text.split(/\s+/).forEach(word => {
      const next = (lines[lines.length - 1] + ' ' + word).trim();
      if (c.measureText(next).width <= width || !lines[lines.length - 1]) lines[lines.length - 1] = next; else lines.push(word);
    });
    if (lines.length > max) lines.splice(max - 1, lines.length, fit(c, lines.slice(max - 1).join(' '), width));
    return lines.map(line => fit(c, line, width));
  };
  const initials = name => name.trim().split(/\s+/).slice(0, 2).map(w => w[0] || '').join('').toUpperCase();
  const shortName = name => { const w = name.trim().split(/\s+/); return w.length > 1 ? `${w[0]} ${w[w.length - 1][0].toUpperCase()}.` : name; };

  return {
    formations: data.formations, id: null, photos: true, fullNames: true, busy: false, pages: [], info: '',
    message: 'Rendez votre projet aujourd’hui sur MY EVC.',
    canShare: false, canCopy: !!(navigator.clipboard && window.ClipboardItem),
    get current() { return this.formations.find(f => f.id === this.id) || {id: null, nom: '', code: '', etudiants: []}; },

    init() {
      try { this.canShare = !!navigator.canShare?.({files: [new File([''], 'a.png', {type: 'image/png'})]}); } catch (_) {}
      const first = this.formations.find(f => f.id === data.choix) || this.formations.find(f => f.etudiants.length) || this.formations[0];
      if (first) this.choose(first.id);
    },
    destroy() { turn++; this.pages.forEach(p => URL.revokeObjectURL(p.url)); },
    choose(id) { this.id = id; this.info = ''; this.draw(); },

    async draw() {
      const mine = ++turn;
      this.busy = true;
      const list = this.current.etudiants;
      const total = Math.ceil(list.length / PER_PAGE), size = Math.ceil(list.length / (total || 1));
      const [logo] = await Promise.all([load(data.logo), ...['700 80px ' + TITLE, '600 30px ' + TITLE, '500 26px ' + TEXT, '700 32px ' + TEXT].map(f => document.fonts.load(f))]);
      const images = this.photos ? await Promise.all(list.map(s => load(s.photo))) : [];
      const pages = [];
      for (let p = 0; p < total; p++) {
        const canvas = this.page(list.slice(p * size, (p + 1) * size), images.slice(p * size, (p + 1) * size), logo, p, total);
        const blob = await new Promise(resolve => canvas.toBlob(resolve, 'image/png'));
        pages.push({blob, url: URL.createObjectURL(blob), name: `retards-${this.current.code}-${data.jour}${total > 1 ? '-' + (p + 1) : ''}.png`});
      }
      if (mine !== turn) { pages.forEach(p => URL.revokeObjectURL(p.url)); return; }
      this.pages.forEach(p => URL.revokeObjectURL(p.url));
      this.pages = pages;
      this.busy = false;
    },

    page(rows, images, logo, index, total) {
      const ROW = rows.length < 5 ? 152 : 134, panel = rows.length * ROW + 24;
      const canvas = document.createElement('canvas');
      canvas.width = W; canvas.height = HEAD + panel + FOOT;
      const c = canvas.getContext('2d');
      c.textBaseline = 'alphabetic';
      c.fillStyle = '#1E1B4B'; c.fillRect(0, 0, W, canvas.height);

      if (logo) { const h = 84; c.drawImage(logo, M, 54, logo.naturalWidth * h / logo.naturalHeight, h); }
      c.textAlign = 'right'; c.fillStyle = '#C9C7E8'; c.font = `500 28px ${TEXT}`;
      c.fillText(data.date + (total > 1 ? `  ·  ${index + 1}/${total}` : ''), W - M, 106);
      c.textAlign = 'left'; c.fillStyle = '#FFFFFF'; c.font = `700 84px ${TITLE}`; c.letterSpacing = '-2px';
      c.fillText('Projets en retard', M, 256); c.letterSpacing = '0px';
      const count = this.current.etudiants.length;
      c.fillStyle = '#FF8A6B'; c.font = `600 36px ${TITLE}`;
      c.fillText(`${this.current.nom}  ·  ${count} étudiant${count > 1 ? 's' : ''}`, M, 318);

      c.fillStyle = '#FFFFFF'; c.beginPath(); c.roundRect(M - 24, HEAD, W - 2 * M + 48, panel, 28); c.fill();
      rows.forEach((s, i) => {
        const top = HEAD + 12 + i * ROW, mid = top + ROW / 2, R = 44, cx = M + 8 + R;
        if (i) { c.fillStyle = '#E9E8F3'; c.fillRect(M + 8, top, W - 2 * M - 16, 2); }
        let x = M + 8;
        if (this.photos) {
          c.save(); c.beginPath(); c.arc(cx, mid, R, 0, Math.PI * 2); c.clip();
          c.fillStyle = '#E4E2F3'; c.fillRect(cx - R, mid - R, 2 * R, 2 * R);
          const img = images[i];
          if (img) {
            const k = 2 * R / Math.min(img.naturalWidth, img.naturalHeight), w = img.naturalWidth * k, h = img.naturalHeight * k;
            c.imageSmoothingQuality = 'high'; c.drawImage(img, cx - w / 2, mid - R - (h - 2 * R) * .2, w, h);
          } else {
            c.fillStyle = '#1E1B4B'; c.font = `700 30px ${TITLE}`; c.textAlign = 'center'; c.fillText(initials(s.nom), cx, mid + 11); c.textAlign = 'left';
          }
          c.restore(); x = cx + R + 26;
        }
        const days = s.jours === 1 ? '1 jour' : `${s.jours} jours`;
        c.font = `700 30px ${TEXT}`;
        const pill = c.measureText(days).width + 44, px = W - M - 8 - pill, width = px - x - 24;
        c.fillStyle = '#FDE7E1'; c.beginPath(); c.roundRect(px, mid - 29, pill, 58, 29); c.fill();
        c.fillStyle = '#B5331A'; c.fillText(days, px + 22, mid + 11);
        c.fillStyle = '#1E1B4B'; c.font = `700 33px ${TEXT}`;
        c.fillText(fit(c, this.fullNames ? s.nom : shortName(s.nom), width), x, mid - 8);
        c.fillStyle = '#5B5A78'; c.font = `500 26px ${TEXT}`;
        const more = s.autres ? ` + ${s.autres} autre${s.autres > 1 ? 's' : ''}` : '';
        c.fillText(fit(c, s.projet, width - c.measureText(more).width) + more, x, mid + 32);
      });

      c.font = `600 32px ${TITLE}`; c.fillStyle = '#FFFFFF';
      const lines = wrap(c, this.message.trim(), W - 2 * M, 2), y = HEAD + panel + (lines.length > 1 ? 60 : 80);
      lines.forEach((line, i) => c.fillText(line, M, y + i * 42));
      c.font = `500 26px ${TEXT}`; c.fillStyle = '#C9C7E8';
      c.fillText('www.ecolevirtuelledescreatifs.com/myevc', M, y + (lines.length - 1) * 42 + 46);
      return canvas;
    },

    async share() {
      try { await navigator.share({files: this.pages.map(p => new File([p.blob], p.name, {type: 'image/png'}))}); }
      catch (e) { if (e.name !== 'AbortError') { this.info = 'Le partage direct n’a pas fonctionné : l’image est téléchargée.'; this.download(); } }
    },
    download() {
      this.pages.forEach((p, i) => setTimeout(() => {
        const a = document.createElement('a'); a.href = p.url; a.download = p.name; document.body.append(a); a.click(); a.remove();
      }, i * 350));
    },
    async copy() {
      try { await navigator.clipboard.write([new ClipboardItem({'image/png': this.pages[0].blob})]); this.info = 'Image copiée : collez-la dans WhatsApp.'; }
      catch (_) { this.info = 'La copie a été refusée par le navigateur : téléchargez l’image.'; }
    },
  };
};

/* Image « Mon éligibilité au certificat » d'un étudiant : photo, formation, conditions remplies et restantes. */
window.evcEligImage = data => {
  const W = 1080, M = 64, TITLE = '"Space Grotesk", sans-serif', TEXT = 'Inter, sans-serif';
  const TONS = {eligible: ['#0E7A4B', '#DDF5E8'], certifie: ['#2F5FD0', '#E1E9FB'], encours: ['#94590A', '#FFEFCF']};
  const load = src => src ? new Promise(resolve => {
    const img = new Image(); img.onload = () => resolve(img); img.onerror = () => resolve(null);
    const url = new URL(src, location.href); img.src = url.pathname + url.search;   // même origine que la page, sinon l'image ne peut pas être enregistrée
  }) : Promise.resolve(null);
  const wrap = (c, text, width) => {
    const lines = [''];
    text.trim().split(/\s+/).forEach(word => {
      const last = lines.length - 1, next = (lines[last] + ' ' + word).trim();
      if (!lines[last] || c.measureText(next).width <= width) lines[last] = next; else lines.push(word);
    });
    return lines;
  };
  let turn = 0;
  return {
    url: null, blob: null, busy: true, envoi: false, info: '',
    message: data.etat === 'encours' ? 'Encore un effort : votre certificat se rapproche.' : 'Félicitations pour votre parcours !',
    get name() { return `eligibilite-${data.matricule}-${data.jour}.png`; },
    init() { this.draw(); },
    destroy() { turn++; if (this.url) URL.revokeObjectURL(this.url); },
    async draw() {
      const mine = ++turn; this.busy = true;
      const [logo, photo] = await Promise.all([load(data.logo), load(data.photo), ...['700 64px ' + TITLE, '600 34px ' + TITLE, '500 30px ' + TEXT, '700 32px ' + TEXT].map(f => document.fonts.load(f))]);
      const canvas = this.paint(logo, photo);
      const blob = await new Promise(resolve => canvas.toBlob(resolve, 'image/png'));
      if (mine !== turn) return;
      if (this.url) URL.revokeObjectURL(this.url);
      this.blob = blob; this.url = URL.createObjectURL(blob); this.busy = false;
    },
    paint(logo, photo) {
      const canvas = document.createElement('canvas'), c = canvas.getContext('2d');
      const inner = W - 2 * M, col = data.manque.length && data.remplies.length ? (inner - 56) / 2 : inner;
      c.font = `500 30px ${TEXT}`;
      const lists = [['Il vous reste', data.manque, '#C2341D', '✕'], ['Déjà rempli', data.remplies, '#0E7A4B', '✓']].filter(l => l[1].length)
        .map(([t, items, color, mark]) => ({t, color, mark, items: items.map(i => wrap(c, i, col - 58))}));
      const height = l => 62 + l.items.reduce((n, i) => n + i.length * 40 + 20, 0);
      const listH = lists.length ? Math.max(...lists.map(height)) : 0, bar = data.total ? 118 : 0;
      const top = 200, head = 320, panel = head + bar + listH + 50, foot = 190;
      canvas.width = W; canvas.height = top + panel + foot;
      c.textBaseline = 'alphabetic';
      c.fillStyle = '#1E1B4B'; c.fillRect(0, 0, W, canvas.height);
      if (logo) c.drawImage(logo, M, 54, logo.naturalWidth * 84 / logo.naturalHeight, 84);
      c.textAlign = 'right'; c.fillStyle = '#C9C7E8'; c.font = `500 28px ${TEXT}`; c.fillText(data.date, W - M, 106); c.textAlign = 'left';
      c.fillStyle = '#FFFFFF'; c.beginPath(); c.roundRect(M - 28, top, W - 2 * M + 56, panel, 32); c.fill();

      const S = 236, px = M, py = top + 44;
      c.save(); c.beginPath(); c.roundRect(px, py, S, S, 34); c.clip(); c.fillStyle = '#E4E2F3'; c.fillRect(px, py, S, S);
      if (photo) {
        const k = S / Math.min(photo.naturalWidth, photo.naturalHeight), w = photo.naturalWidth * k, h = photo.naturalHeight * k;
        c.imageSmoothingQuality = 'high'; c.drawImage(photo, px + (S - w) / 2, py - (h - S) * .2, w, h);
      } else {
        c.fillStyle = '#1E1B4B'; c.font = `700 84px ${TITLE}`; c.textAlign = 'center';
        c.fillText(data.nom.trim().split(/\s+/).slice(0, 2).map(w => w[0] || '').join('').toUpperCase(), px + S / 2, py + S / 2 + 30); c.textAlign = 'left';
      }
      c.restore();
      const x = px + S + 40, width = W - M - x, [ink, soft] = TONS[data.etat] || TONS.encours;
      c.fillStyle = '#1E1B4B';
      let size = 56, names;
      do { c.font = `700 ${size}px ${TITLE}`; names = wrap(c, data.nom, width); size -= 4; } while (size > 30 && (names.length > 2 || names.some(n => c.measureText(n).width > width)));
      let y = py + 46; names.slice(0, 3).forEach((n, i) => { if (i) y += size + 10; c.fillText(n, x, y); });
      c.fillStyle = '#5B5A78'; c.font = `500 30px ${TEXT}`;
      wrap(c, data.formation, width).slice(0, 2).forEach(l => { y += 44; c.fillText(l, x, y); });
      c.font = `700 30px ${TEXT}`;
      const pill = c.measureText(data.libelle).width + 48;
      c.fillStyle = soft; c.beginPath(); c.roundRect(x, y + 26, pill, 60, 30); c.fill(); c.fillStyle = ink; c.fillText(data.libelle, x + 24, y + 66);

      y = top + head;
      if (data.total) {
        c.fillStyle = '#1E1B4B'; c.font = `600 34px ${TITLE}`; c.fillText(`${data.ok} condition${data.ok > 1 ? 's' : ''} remplie${data.ok > 1 ? 's' : ''} sur ${data.total}`, M, y + 30);
        c.fillStyle = '#E9E8F3'; c.beginPath(); c.roundRect(M, y + 54, inner, 22, 11); c.fill();
        if (data.ok) { c.fillStyle = data.etat === 'encours' ? '#E59A1C' : '#0E7A4B'; c.beginPath(); c.roundRect(M, y + 54, Math.max(22, inner * data.ok / data.total), 22, 11); c.fill(); }
        y += bar;
      }
      lists.forEach((l, i) => {
        const lx = M + i * (col + 56); let ly = y + 32;
        c.fillStyle = '#1E1B4B'; c.font = `600 34px ${TITLE}`; c.fillText(l.t, lx, ly); ly += 58;
        l.items.forEach(lines => {
          c.fillStyle = l.color; c.beginPath(); c.arc(lx + 18, ly - 11, 18, 0, Math.PI * 2); c.fill();
          c.strokeStyle = '#FFFFFF'; c.lineWidth = 4; c.lineCap = 'round'; c.beginPath();
          if (l.mark === '✓') { c.moveTo(lx + 10, ly - 11); c.lineTo(lx + 16, ly - 5); c.lineTo(lx + 26, ly - 17); }
          else { c.moveTo(lx + 12, ly - 17); c.lineTo(lx + 24, ly - 5); c.moveTo(lx + 24, ly - 17); c.lineTo(lx + 12, ly - 5); }
          c.stroke();
          c.fillStyle = '#2B2950'; c.font = `500 30px ${TEXT}`;
          lines.forEach((line, n) => c.fillText(line, lx + 52, ly + n * 40)); ly += lines.length * 40 + 20;
        });
      });
      c.font = `600 34px ${TITLE}`; c.fillStyle = '#FFFFFF'; y = top + panel + 72;
      const lines = wrap(c, this.message, inner).slice(0, 2); lines.forEach((line, i) => c.fillText(line, M, y + i * 42));
      c.font = `500 26px ${TEXT}`; c.fillStyle = '#C9C7E8'; c.fillText('www.ecolevirtuelledescreatifs.com/myevc', M, y + (lines.length - 1) * 42 + 46);
      return canvas;
    },
    file() { return new File([this.blob], this.name, {type: 'image/png'}); },
    download() { const a = document.createElement('a'); a.href = this.url; a.download = this.name; document.body.append(a); a.click(); a.remove(); },
    /* Téléphone : partage direct de l'image. Ordinateur : l'image est téléchargée et la conversation s'ouvre avec le message prêt. */
    async whatsapp() {
      const files = [this.file()];
      let direct = false; try { direct = matchMedia('(pointer: coarse)').matches && !!navigator.canShare?.({files}); } catch (_) {}
      if (direct) {
        try { await navigator.share({files, text: data.texte}); return; } catch (e) { if (e.name === 'AbortError') return; }
      }
      this.download();
      if (data.wa) { window.open(data.wa, '_blank', 'noopener'); this.info = 'L’image est téléchargée. Dans la conversation WhatsApp, ajoutez-la avec le bouton « + ».'; }
      else this.info = 'L’image est téléchargée, mais le numéro WhatsApp de cet étudiant est absent ou incomplet.';
    },
    mail() {
      if (!confirm(`Envoyer cette image à ${data.nom} (${data.email}) ?`)) return;
      this.envoi = true; this.info = '';
      const fin = () => { this.envoi = false; };
      this.$wire.upload('imageBilan', this.file(), () => this.$wire.envoyerBilan().finally(fin), () => { fin(); this.info = 'L’image n’a pas pu être envoyée. Réessayez.'; });
    },
  };
};

(() => {
  let messageAudio;
  let messageSounds = true;
  try { messageSounds = localStorage.getItem('myevc-message-sounds') !== 'off'; } catch (_) {}
  window.evcMessageSoundsEnabled = () => messageSounds;
  const prepareMessageAudio = () => {
    const Audio = window.AudioContext || window.webkitAudioContext;
    if (!Audio) return Promise.reject(new Error('Audio non disponible'));
    try {
      if (!messageAudio || messageAudio.state === 'closed') messageAudio = new Audio();
      const ready = messageAudio.state !== 'running' ? messageAudio.resume() : Promise.resolve();
      const unlock = messageAudio.createBufferSource();
      unlock.buffer = messageAudio.createBuffer(1, 1, messageAudio.sampleRate);
      unlock.connect(messageAudio.destination);
      unlock.onended = () => unlock.disconnect();
      unlock.start();
      return ready;
    } catch (error) { return Promise.reject(error); }
  };
  ['click', 'keydown', 'touchend'].forEach(event => document.addEventListener(event, e => {
    if (e.target.closest('.msg-app')) prepareMessageAudio().catch(() => {});
  }, {capture: true, passive: true}));
  const playMessageSound = async (received = false) => {
    await prepareMessageAudio();
    if (messageAudio.state !== 'running') throw new Error('Audio bloqué');
    const start = messageAudio.currentTime + .02;
    (received ? [880, 660, 880] : [660, 880]).forEach((frequency, i) => {
      const tone = messageAudio.createOscillator();
      const volume = messageAudio.createGain();
      const at = start + i * .12;
      tone.type = 'sine';
      tone.frequency.setValueAtTime(frequency, at);
      volume.gain.setValueAtTime(0, at);
      volume.gain.linearRampToValueAtTime(.18, at + .01);
      volume.gain.exponentialRampToValueAtTime(.001, at + .12);
      tone.connect(volume);
      volume.connect(messageAudio.destination);
      tone.start(at);
      tone.stop(at + .13);
      tone.onended = () => { tone.disconnect(); volume.disconnect(); };
    });
  };
  const soundError = () => window.evcToast('Son indisponible : autorisez l’audio pour ce site et vérifiez le volume de votre appareil.', 'warn');
  window.addEventListener('message-envoye', () => { if (messageSounds) playMessageSound().catch(soundError); });
  window.addEventListener('message-recu', () => { if (messageSounds) playMessageSound(true).catch(soundError); });
  window.evcToggleMessageSounds = () => {
    messageSounds = !messageSounds;
    try { localStorage.setItem('myevc-message-sounds', messageSounds ? 'on' : 'off'); } catch (_) {}
    window.dispatchEvent(new CustomEvent('message-sound-setting', {detail: {enabled: messageSounds}}));
    if (messageSounds) playMessageSound().catch(soundError);
  };
  document.addEventListener('click', e => {
    if (e.target.closest('[data-message-sound-test]')) playMessageSound().catch(soundError);
  });
  const THEMES = ['auto', 'dark', 'light'];
  let selectedTheme = 'auto';
  const applyTheme = t => {
    const html = document.documentElement;
    if (t === 'auto') html.removeAttribute('data-theme'); else html.setAttribute('data-theme', t);
    document.querySelectorAll('[data-theme-toggle]').forEach(button => {
      button.classList.toggle('active', t === 'dark');
      button.setAttribute('aria-pressed', String(t === 'dark'));
      button.setAttribute('title', `Thème : ${({auto: 'automatique', dark: 'sombre', light: 'clair'})[t]}`);
    });
  };
  const restoreTheme = () => {
    try { const saved = localStorage.getItem('myevc-theme'); if (THEMES.includes(saved)) selectedTheme = saved; } catch (_) {}
    applyTheme(selectedTheme);
  };
  restoreTheme();
  document.addEventListener('DOMContentLoaded', restoreTheme);

  /* Toast Bootstrap. kind : ok | warn | bad | info */
  window.evcToast = (msg, kind = 'ok') => {
    const icon = {ok: 'fa-circle-check', warn: 'fa-triangle-exclamation', bad: 'fa-circle-xmark', info: 'fa-circle-info'}[kind] || 'fa-circle-check';
    const box = document.getElementById('toasts'); if (!box || !window.bootstrap) return;
    const el = document.createElement('div');
    el.className = 'toast align-items-center border-0'; el.setAttribute('role', 'status');
    el.innerHTML = `<div class="d-flex"><div class="toast-body d-flex gap-2 align-items-center"><i class="fa-solid ${icon}" style="color:var(--accent)"></i><span></span></div><button type="button" class="btn-close btn-close-white me-2 m-auto" data-bs-dismiss="toast" aria-label="Fermer"></button></div>`;
    el.querySelector('span').innerHTML = msg;
    box.appendChild(el); const t = new bootstrap.Toast(el, {delay: 3600}); t.show();
    el.addEventListener('hidden.bs.toast', () => el.remove());
  };

  document.addEventListener('click', e => {
    const b = e.target.closest('[data-theme-toggle]'); if (!b) return;
    const next = THEMES[(THEMES.indexOf(selectedTheme) + 1) % THEMES.length];
    selectedTheme = next;
    try { localStorage.setItem('myevc-theme', next); } catch (_) {}
    applyTheme(next);
    evcToast(`Thème : ${({auto: 'automatique', dark: 'sombre', light: 'clair'})[next]}`, 'info');
  });

  /* Messages flash du serveur et événements Livewire */
  const flash = () => document.querySelectorAll('[data-flash-toast]').forEach(el => { evcToast(el.dataset.flashToast); el.remove(); });
  document.addEventListener('DOMContentLoaded', flash);
  document.addEventListener('livewire:navigated', () => {
    restoreTheme();
    flash();
    document.querySelectorAll('.offcanvas-backdrop').forEach(b => b.remove());
    document.body.style.overflow = '';
    const t = document.querySelector('.topbar'); if (t) t.classList.toggle('scrolled', window.scrollY > 4);
  });
  document.addEventListener('livewire:init', () => {
    Livewire.on('toast', ({message, kind}) => evcToast(message, kind || 'ok'));
    Livewire.on('open-url', ({url}) => { const w = window.open(url, '_blank', 'noopener'); if (!w) location.href = url; });
  });
  window.addEventListener('scroll', () => { const t = document.querySelector('.topbar'); if (t) t.classList.toggle('scrolled', window.scrollY > 4); }, {passive: true});
})();

/* Boutons d'action de la barre du haut : ils sont rendus hors du composant Livewire de la page,
   on relaie donc le clic (wire:click="methode" ou "methode(args)") vers ce composant. */
document.addEventListener('click', (e) => {
  const btn = e.target.closest('.topbar [wire\\:click], .t-cta[wire\\:click]');
  if (!btn || btn.closest('#view') || !window.Livewire) return;
  const root = document.querySelector('#view [wire\\:id]');
  if (!root) return;
  e.preventDefault();
  const m = btn.getAttribute('wire:click').trim().match(/^([\w$]+)\s*(?:\((.*)\))?$/s);
  if (!m) return;
  let args = [];
  try { args = m[2] ? JSON.parse('[' + m[2].replace(/'/g, '"') + ']') : []; } catch (_) { args = []; }
  const wire = Livewire.find(root.getAttribute('wire:id'));
  if (m[1] === '$set') wire.$set(...args); else wire.$call(m[1], ...args);
});
