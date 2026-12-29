/**
 * @package   Astroid Framework
 * @author    Astroid Framework Team https://astroidframe.work
 * @copyright Copyright (C) 2026 AstroidFrame.work.
 * @license https://www.gnu.org/licenses/gpl-2.0.html GNU/GPLv2 or Later
 *
 * Runs inside the preview frame of the Astroid builder. The site adds it only in builder mode.
 * It tells the builder which part of the layout the editor points at and replaces the sections
 * of the page that changed after the draft was saved, without reloading the whole page.
 *
 * In builder mode every section, row, column and element of the page carries:
 *   data-astroid-path         where it is in the layout data: "section/row/column/element" indexes
 *   data-astroid-kind         section | row | column | element
 *   data-astroid-type         the element type (heading, module_position...), or the kind
 *   data-astroid-id           the id in the layout data (old layouts repeat ids: use the path)
 *   data-astroid-layout       only inside a sub layout or article layout: its name
 *   data-astroid-layout-type  and its type (layouts, article_layouts; "page" for a page layout that is not the edited one)
 *
 * Messages to the builder (window.parent), all with source "astroid-canvas":
 *   ready     { elements, url, title }   the page is loaded
 *   select    { element }             the editor clicked an element
 *   hover     { element|null }
 *   updated   { changed, reloaded, elements }   a refresh finished; changed lists the sections
 *                                     replaced, elements what is on the page now
 *   leaving   { url }                 the frame goes to another page of the site
 *   action    { name, element }       the editor pressed a button on the marked element, or
 *                                     the place holder of an empty column (name "add")
 *   move      { element, to, place }  the editor dragged a section, row or element: to is the
 *                                     part it was dropped at, place is before | after | inside
 *                                     (inside: into a column or section that is empty)
 *   dropped   { to, place }           a new element dragged from the builder (see dragover)
 *                                     was dropped at a part of the page
 *   shortcut  { name }                undo | redo: the editor pressed the keys inside the frame
 *   (hover is answered with  hovertools: the buttons of that part are then shown on it without
 *   a click; a press comes as  action { name, element, hover: true })
 *   insert    { element, place }      the + on the line between two sections was pressed: a new
 *                                     section is wanted before | after that section
 *   edittext  { element }             the editor double-clicked an element: its text is to be
 *                                     changed in place (answered with  inline, see below)
 *   inline    { element, name, value, done, cancel }   the text of the field  name  as it is
 *                                     typed in the page; done: the editing ended, cancel: with
 *                                     Escape, the text goes back to what it was
 *   spacing   { element, side, value, width, now }   the editor dragged the upper or the lower
 *                                     padding of the marked part: side is top | bottom, value
 *                                     the new padding in px, width the width of the view, now
 *                                     the padding of all four sides in px as the page shows it
 *   colsize   { element, delta }      the editor dragged the border between a column (element)
 *                                     and the next one: the column gets delta twelfths wider,
 *                                     the next one as much narrower
 *   cantype   { element, can }        the answer to a select with fields: whether the marked
 *                                     element shows a text that can be typed in place
 *   error     { message }
 * Messages from the builder, all with source "astroid-builder":
 *   refresh                           the draft changed: fetch the page again and update
 *   select    { path, layout, layoutType, scroll }   mark an element as selected and scroll to
 *                                     it (scroll: false only marks it)
 *   (select also takes tools: [{ name, label, disabled }], the buttons shown on the marked
 *   element; a press comes back as the message  action { name, element }. The tool "drag" is
 *   a handle: the marked element is dragged by it, also on a touch screen; select also takes
 *   insertLabel, the name of the + between two sections, and fields, the text fields of the
 *   element as in  inline  below: it is answered with  cantype; and padding: true when the
 *   part has a padding setting, with paddingNames { top, bottom }: the part then gets a handle
 *   at its upper and its lower edge that changes that padding, see  spacing; and columns: true
 *   when the widths of the columns may be changed: the borders between the columns of the row
 *   of the marked part then get a handle, see  colsize)
 *   hovertools { path, layout, layoutType, tools }   the buttons of the part the pointer is on
 *                                     (see hover); no tools: the part has none
 *   show      { path, layout, layoutType }   scroll to an element without marking it
 *   interact  { enabled }             let clicks reach the page (open an off-canvas, a tab, an
 *                                     accordion) instead of selecting; a link to another page of
 *                                     the site shows that page in builder mode, other links do
 *                                     nothing
 *   dragover  { x, y, layout, layoutType }   a new element is dragged from the builder over
 *                                     this point of the page (x below 0: outside the page); the
 *                                     place it would be dropped at is marked
 *   dragend   { drop }                that drag ended; with drop the answer is  dropped
 *   open      { url }                 show another page of the site in builder mode
 *   reload                            reload the whole frame
 *   inline    { path, layout, layoutType, fields }   the answer to edittext: the text fields of
 *                                     that element, [{ name, value, rich }], the most likely
 *                                     first. The part of the page that shows one of them exactly
 *                                     as it is stored becomes editable; when none does, nothing
 *                                     happens. While it is edited the page is not refreshed: the
 *                                     builder sends  refresh  after the message with done.
 */
(function () {
    'use strict';

    if (window.parent === window || window.__astroidCanvas) {
        return;
    }
    window.__astroidCanvas = true;

    var ORIGIN = window.location.origin;
    var SELECTOR = '[data-astroid-path]';
    var snapshot = null;   // the sections of the page as the server last sent them: [{ id, html }]
    var refreshing = false;
    var queued = false;
    var selected = null;   // { node, ref }
    var interactive = false;
    var tools = [];        // the buttons of the marked element: [{ name, label, disabled }]
    var bar = null;
    var drag = null;       // the part that is dragged: { node, ref, kind, x, y, active, target }
    var dropMark = null;
    var dragged = false;   // a drag just ended: the click that follows it selects nothing
    var current = null;    // the layout that is edited: { layout, layoutType }, from the builder
    var hoverNode = null;  // the part the pointer is on
    var hoverBar = null;   // its buttons, shown in its corner while it is not the marked part
    var adder = null;      // the line with a + between two sections
    var addAt = null;      // where it is shown: { node, place }
    var insertLabel = '';
    var padOn = false;     // the marked part has a padding that can be dragged
    var pads = null;       // the two handles: { top, bottom, label }
    var padDrag = null;    // { node, side, from, start, value }
    var padKept = [];      // parts that still carry a dragged padding: [{ node, side, value, armed, tries }]
    var colsOn = false;    // the columns of the row of the marked part can be made wider and narrower
    var colBars = [];      // the handles between two columns
    var colDrag = null;    // { bar, left, right, from, unit, a, b, delta, id }
    var colKept = [];      // columns that still carry a dragged width: [{ node, armed }]
    var colLabel = null;
    var padWatch = null;   // follows the size of the marked part
    var padSeen = null;
    var asked = null;      // the double-clicked element, until the builder names its text fields: { node, target, x, y }
    var editing = null;    // the text that is typed in place: { node, ref, name, before, last, rich, timer }
    var ICONS = {
        add: 'M7 3h2v4h4v2H9v4H7V9H3V7h4z',
        drag: 'M5 2h2v2H5zM9 2h2v2H9zM5 7h2v2H5zM9 7h2v2H9zM5 12h2v2H5zM9 12h2v2H9z',
        up: 'M8 3l5 6H9v4H7V9H3z',
        down: 'M8 13l5-6H9V3H7v4H3z',
        duplicate: 'M3 5h8v9H3zM5 2h8v9h-1V3H5z',
        remove: 'M4 4l8 8M12 4l-8 8'
    };

    function send(type, data) {
        var message = data || {};
        message.source = 'astroid-canvas';
        message.type = type;
        window.parent.postMessage(message, ORIGIN);
    }

    function refOf(node) {
        return {
            path: node.getAttribute('data-astroid-path'),
            layout: node.getAttribute('data-astroid-layout') || '',
            layoutType: node.getAttribute('data-astroid-layout-type') || ''
        };
    }

    function describe(node) {
        if (!node) {
            return null;
        }
        var rect = node.getBoundingClientRect();
        var element = refOf(node);
        element.id = node.getAttribute('data-astroid-id');
        element.kind = node.getAttribute('data-astroid-kind');
        element.type = node.getAttribute('data-astroid-type');
        element.rect = { top: rect.top, left: rect.left, width: rect.width, height: rect.height };
        // A part of a sub layout also names the element that includes the sub layout: the builder
        // selects that one when the sub layout is not what is being edited.
        var host = hostOf(node);
        if (host) {
            element.host = refOf(host);
            element.host.type = host.getAttribute('data-astroid-type');
        }
        return element;
    }

    // The nearest part around a part that belongs to another layout than the part itself.
    function hostOf(node) {
        var own = refOf(node);
        for (var up = node.parentElement ? node.parentElement.closest(SELECTOR) : null; up; up = up.parentElement ? up.parentElement.closest(SELECTOR) : null) {
            var ref = refOf(up);
            if (ref.layout !== own.layout || ref.layoutType !== own.layoutType) {
                return up;
            }
        }
        return null;
    }

    function find(ref) {
        if (!ref || typeof ref.path !== 'string') {
            return null;
        }
        // A sticky header repeats the header: stay on the copy that was clicked.
        if (selected && document.documentElement.contains(selected.node)) {
            var same = refOf(selected.node);
            if (same.path === ref.path && same.layout === (ref.layout || '') && same.layoutType === (ref.layoutType || '')) {
                return selected.node;
            }
        }
        var nodes = document.querySelectorAll(SELECTOR);
        for (var i = 0; i < nodes.length; i++) {
            var other = refOf(nodes[i]);
            if (other.path === ref.path && other.layout === (ref.layout || '') && other.layoutType === (ref.layoutType || '')) {
                return nodes[i];
            }
        }
        return null;
    }

    // The outermost marked elements: the sections of the page layout.
    function topLevel(root) {
        var result = [];
        var nodes = root.querySelectorAll(SELECTOR);
        for (var i = 0; i < nodes.length; i++) {
            if (!nodes[i].parentElement || !nodes[i].parentElement.closest(SELECTOR)) {
                result.push(nodes[i]);
            }
        }
        return result;
    }

    /**
     * The scripts the page prints outside of its sections. A widget can start itself from there:
     * a carousel is started by a script in the head that names the id of its element.
     */
    function pageScripts(root) {
        var result = [];
        Array.prototype.forEach.call(root.querySelectorAll('script:not([src])'), function (node) {
            var type = (node.getAttribute('type') || '').toLowerCase();
            if ((type === '' || type === 'text/javascript') && !node.closest(SELECTOR) && node.textContent.indexOf('#') !== -1) {
                result.push(node.textContent);
            }
        });
        return result;
    }

    // Those of the scripts that name an id of the section, or of a part in it.
    function scriptsFor(node, scripts) {
        if (!scripts.length) {
            return [];
        }
        var names = [];
        var collect = function (part) {
            var id = part.getAttribute('id');
            if (id && id.length > 3) {
                names.push('#' + id);
            }
        };
        collect(node);
        Array.prototype.forEach.call(node.querySelectorAll('[id]'), collect);
        return scripts.filter(function (text) {
            return names.some(function (name) {
                return text.indexOf(name) !== -1;
            });
        });
    }

    // A section that only moved has new paths and nothing else: compare without them. The scripts
    // that start its widgets belong to it: when one changes, the section is put in again.
    function snapshotOf(nodes, scripts) {
        return nodes.map(function (node) {
            return {
                id: node.getAttribute('data-astroid-id'),
                html: node.outerHTML.replace(/ data-astroid-path="[^"]*"/g, '') + scriptsFor(node, scripts || []).join('\n')
            };
        });
    }

    function ids(list) {
        return list.map(function (item) {
            return item.id;
        });
    }

    function unique(values) {
        var seen = {};
        for (var i = 0; i < values.length; i++) {
            if (seen[values[i]]) {
                return false;
            }
            seen[values[i]] = true;
        }
        return true;
    }

    function addStyles() {
        var style = document.createElement('style');
        style.id = 'astroid-canvas-style';
        style.textContent =
            '[data-astroid-path]{cursor:pointer}' +
            '[data-astroid-hover]{outline:1px dashed #8e2de2 !important;outline-offset:-1px}' +
            '[data-astroid-selected],[data-astroid-selected-part]{outline:2px solid #8e2de2 !important;outline-offset:-2px}' +
            '.astroid-canvas-bar{position:fixed;z-index:2147483000;display:none;gap:1px;padding:2px;border-radius:4px;background:#8e2de2;box-shadow:0 2px 6px rgba(0,0,0,.25);line-height:0}' +
            '.astroid-canvas-bar button{all:unset;box-sizing:border-box;width:26px;height:26px;display:inline-flex;align-items:center;justify-content:center;border-radius:3px;color:#fff;cursor:pointer}' +
            '.astroid-canvas-bar button:hover,.astroid-canvas-bar button:focus-visible{background:rgba(255,255,255,.22)}' +
            '.astroid-canvas-bar button[disabled]{opacity:.4;cursor:default;background:none}' +
            '.astroid-canvas-bar svg{width:16px;height:16px;fill:currentColor;stroke:none}' +
            '.astroid-canvas-bar [data-act="remove"] svg{fill:none;stroke:currentColor;stroke-width:2;stroke-linecap:round}' +
            '.astroid-canvas-bar [data-act="drag"]{cursor:grab;touch-action:none}' +
            '[data-astroid-empty]{box-sizing:border-box;min-height:56px;margin:4px 0;display:flex;align-items:center;justify-content:center;border:1px dashed #8e2de2;border-radius:4px;color:#8e2de2;font:400 24px/1 sans-serif;cursor:pointer}' +
            '[data-astroid-empty]::before{content:"+"}' +
            '[data-astroid-empty]:hover{background:rgba(142,45,226,.08)}' +
            '[data-astroid-blank]{box-sizing:border-box;min-height:56px;margin:4px 0;padding:8px 12px;display:flex;align-items:center;justify-content:center;border:1px dashed #9aa0a6;border-radius:4px;background:rgba(128,128,128,.08);color:#6c757d;font:400 13px/1.4 sans-serif;text-align:center;cursor:pointer}' +
            '[data-astroid-blank]::before{content:attr(data-astroid-blank)}' +
            '#astroid-canvas-drop{position:fixed;z-index:2147482999;display:none;box-sizing:border-box;pointer-events:none;background:#8e2de2;border-radius:2px}' +
            '#astroid-canvas-drop[data-place="inside"]{background:rgba(142,45,226,.15);outline:2px dashed #8e2de2;outline-offset:-2px}' +
            '#astroid-canvas-hoverbar{z-index:2147482999;border-radius:0 0 0 4px;box-shadow:none}' +
            // A map or a video in a frame would take every click and the pointer itself: while the
            // page is edited it is a picture.
            'html:not([data-astroid-interact]) [data-astroid-path] iframe,html:not([data-astroid-interact]) [data-astroid-path] object,html:not([data-astroid-interact]) [data-astroid-path] embed{pointer-events:none !important}' +
            '[data-astroid-dragged]{opacity:.4 !important}' +
            '.astroid-canvas-pad{position:fixed;z-index:2147482990;display:none;box-sizing:border-box;min-height:6px;background:rgba(142,45,226,0);cursor:ns-resize;touch-action:none;transition:background-color .12s}' +
            '.astroid-canvas-pad:hover,.astroid-canvas-pad[data-on]{background:rgba(142,45,226,.2)}' +
            '.astroid-canvas-pad::after{content:"";position:absolute;left:25%;width:36px;height:4px;margin-left:-18px;border-radius:2px;background:#8e2de2;opacity:.55}' +
            '.astroid-canvas-pad[data-side="top"]::after{bottom:1px}.astroid-canvas-pad[data-side="bottom"]::after{top:1px}' +
            '.astroid-canvas-pad:hover::after,.astroid-canvas-pad[data-on]::after{opacity:1}' +
            '.astroid-canvas-col{position:fixed;z-index:2147482989;display:none;box-sizing:border-box;width:12px;margin-left:-6px;cursor:col-resize;touch-action:none;background:rgba(142,45,226,0);transition:background-color .12s}' +
            '.astroid-canvas-col::after{content:"";position:absolute;top:50%;left:4px;width:4px;height:36px;max-height:60%;margin-top:-18px;border-radius:2px;background:#8e2de2;opacity:.55}' +
            '.astroid-canvas-col:hover,.astroid-canvas-col[data-on]{background:rgba(142,45,226,.2)}' +
            '.astroid-canvas-col:hover::after,.astroid-canvas-col[data-on]::after{opacity:1}' +
            'html[data-astroid-colsizing],html[data-astroid-colsizing] *{cursor:col-resize !important;-webkit-user-select:none !important;user-select:none !important}' +
            '#astroid-canvas-collabel,#astroid-canvas-padlabel{position:fixed;z-index:2147482991;display:none;padding:2px 6px;border-radius:3px;background:#8e2de2;color:#fff;font:600 11px/1.4 sans-serif;pointer-events:none;white-space:nowrap}' +
            'html[data-astroid-padding],html[data-astroid-padding] *{cursor:ns-resize !important;-webkit-user-select:none !important;user-select:none !important}' +
            '[data-astroid-editing]{outline:2px dashed #8e2de2 !important;outline-offset:2px;cursor:text !important;-webkit-user-select:text !important;user-select:text !important;min-width:1em}' +
            '#astroid-canvas-add{position:fixed;z-index:2147482998;display:none;height:2px;margin-top:-1px;background:#8e2de2;pointer-events:none}' +
            '#astroid-canvas-add button{all:unset;box-sizing:border-box;position:absolute;left:50%;top:50%;width:28px;height:28px;margin:-14px 0 0 -14px;display:flex;align-items:center;justify-content:center;border-radius:50%;background:#8e2de2;color:#fff;box-shadow:0 2px 6px rgba(0,0,0,.25);cursor:pointer;pointer-events:auto}' +
            '#astroid-canvas-add button:hover,#astroid-canvas-add button:focus-visible{background:#6f1fb8}' +
            '#astroid-canvas-add svg{width:16px;height:16px;fill:currentColor}' +
            'html[data-astroid-dragging],html[data-astroid-dragging] *{cursor:grabbing !important;-webkit-user-select:none !important;user-select:none !important}';
        document.head.appendChild(style);
    }

    function mark(attribute, node) {
        var old = document.querySelectorAll('[' + attribute + ']');
        for (var i = 0; i < old.length; i++) {
            if (old[i] !== node) {
                old[i].removeAttribute(attribute);
            }
        }
        if (node) {
            node.setAttribute(attribute, '');
        }
    }

    // The buttons of the marked element sit on its top right corner, inside it when there is no
    // room above.
    // How much of the top of the view a sticky or fixed header of the template covers.
    function topInset() {
        if (!document.elementsFromPoint) {
            return 0;
        }
        var stack = document.elementsFromPoint(Math.round(window.innerWidth / 2), 2);
        for (var i = 0; i < stack.length; i++) {
            for (var node = stack[i]; node && node !== document.body && node !== document.documentElement; node = node.parentElement) {
                if (node === bar) {
                    break;
                }
                var position = window.getComputedStyle(node).position;
                if (position === 'fixed' || position === 'sticky') {
                    var rect = node.getBoundingClientRect();
                    if (rect.top <= 2 && rect.bottom < window.innerHeight / 2 && rect.width > window.innerWidth / 2) {
                        return Math.max(0, rect.bottom);
                    }
                }
            }
        }
        return 0;
    }

    // The buttons of the marked element sit above its top right corner. They stay inside the view
    // while a part of the element is in view: under a sticky header, and over the element when
    // there is no room above it.
    function placeBar() {
        placePads();
        placeCols();
        if (!bar) {
            return;
        }
        var node = selected ? selected.node : null;
        if (!node || interactive || (drag && drag.active) || !tools.length || !document.documentElement.contains(node)) {
            bar.style.display = 'none';
            return;
        }
        var shown = shownPart(node);
        var rect = shown.getBoundingClientRect();
        // A part that is fixed to the view is not covered by itself: its buttons hang under it.
        var pinned = shown !== node;
        var inset = pinned ? 0 : topInset();
        if (rect.bottom <= inset || rect.top >= window.innerHeight || (rect.width === 0 && rect.height === 0)) {
            bar.style.display = 'none';
            return;
        }
        bar.style.display = 'flex';
        var top = pinned ? rect.bottom : Math.max(inset, rect.top - bar.offsetHeight);
        top = Math.min(top, window.innerHeight - bar.offsetHeight);
        var left = Math.min(rect.right, window.innerWidth) - bar.offsetWidth;
        bar.style.top = top + 'px';
        bar.style.left = Math.max(0, left) + 'px';
    }

    // A template may show a part of an element fixed to the view (a sticky header inside the
    // header element). When that part was clicked and shows, the buttons belong to it.
    function shownPart(node) {
        var part = selected && selected.node === node ? selected.part : null;
        if (!part || !node.contains(part)) {
            return node;
        }
        var style = window.getComputedStyle(part);
        var rect = part.getBoundingClientRect();
        var shown = style.display !== 'none' && style.visibility !== 'hidden' && parseFloat(style.opacity) > 0.1
            && rect.height > 0 && rect.bottom > 0 && rect.top < window.innerHeight;
        return shown ? part : node;
    }

    function fixedPart(target, node) {
        for (var part = target; part && part !== node; part = part.parentElement) {
            var position = window.getComputedStyle(part).position;
            if (position === 'fixed' || position === 'sticky') {
                return part;
            }
        }
        return null;
    }

    var placing = false;
    var settling = null;
    var nudging = null;
    // A sticky header slides in or out after the scroll has ended: look again a little later.
    function placeLater() {
        placeSoon();
        window.clearTimeout(settling);
        settling = window.setTimeout(function () {
            placeBar();
            settling = window.setTimeout(placeBar, 600);
        }, 250);
    }
    function placeSoon() {
        if (placing) {
            return;
        }
        placing = true;
        window.requestAnimationFrame(function () {
            placing = false;
            placeBar();
        });
    }

    // Scroll to an element so that its top, and the buttons above it, are clear of a sticky header.
    function bringIntoView(node) {
        var rect = node.getBoundingClientRect();
        var room = topInset() + 40;
        if (rect.top >= room && rect.bottom <= window.innerHeight) {
            return;
        }
        if (rect.top >= room && rect.top < window.innerHeight - 80 && rect.height > window.innerHeight - room) {
            return;
        }
        window.scrollBy({ top: rect.top - room, behavior: 'smooth' });
        // A sticky header may only show once the page has moved: make room for it then.
        window.clearTimeout(nudging);
        var nudge = function (again) {
            if (!document.documentElement.contains(node)) {
                return;
            }
            var now = node.getBoundingClientRect();
            var need = topInset() + 40;
            if (now.top < need && now.top > -40) {
                window.scrollBy({ top: now.top - need, behavior: 'smooth' });
            } else if (again) {
                nudging = window.setTimeout(nudge, 1200);
            }
        };
        nudging = window.setTimeout(function () {
            nudge(true);
        }, 700);
    }

    function newBar(id) {
        var made = document.createElement('div');
        made.id = id;
        made.className = 'astroid-canvas-bar';
        made.setAttribute('role', 'toolbar');
        document.body.appendChild(made);
        return made;
    }

    function drawBar() {
        if (!bar) {
            bar = newBar('astroid-canvas-bar');
        }
        fillBar(bar, tools);
        placeBar();
    }

    function fillBar(bar, tools) {
        while (bar.firstChild) {
            bar.removeChild(bar.firstChild);
        }
        tools.forEach(function (tool) {
            if (!ICONS[tool.name]) {
                return;
            }
            var button = document.createElement('button');
            button.type = 'button';
            button.setAttribute('data-act', tool.name);
            button.title = String(tool.label || tool.name);
            button.setAttribute('aria-label', button.title);
            if (tool.disabled) {
                button.disabled = true;
            }
            var svg = document.createElementNS('http://www.w3.org/2000/svg', 'svg');
            svg.setAttribute('viewBox', '0 0 16 16');
            svg.setAttribute('aria-hidden', 'true');
            var shape = document.createElementNS('http://www.w3.org/2000/svg', 'path');
            shape.setAttribute('d', ICONS[tool.name]);
            svg.appendChild(shape);
            button.appendChild(svg);
            bar.appendChild(button);
        });
    }

    // ---- the buttons of the part the pointer is on, without a click ----

    function hideHoverBar() {
        if (hoverBar) {
            hoverBar.style.display = 'none';
        }
    }

    // In the upper corner of the part, inside it: the way to them does not cross another part.
    function placeHoverBar() {
        if (!hoverBar || hoverBar.style.display === 'none') {
            return;
        }
        var node = hoverNode;
        if (!node || interactive || (drag && drag.active) || !hoverBar.firstChild || (selected && selected.node === node) || !document.documentElement.contains(node)) {
            hideHoverBar();
            return;
        }
        var rect = node.getBoundingClientRect();
        if (rect.bottom <= 0 || rect.top >= window.innerHeight || (rect.width === 0 && rect.height === 0)) {
            hideHoverBar();
            return;
        }
        var top = Math.min(Math.max(rect.top, topInset()), Math.max(rect.top, rect.bottom - hoverBar.offsetHeight));
        top = Math.max(0, Math.min(top, window.innerHeight - hoverBar.offsetHeight));
        var left = Math.max(0, Math.min(rect.right, window.innerWidth) - hoverBar.offsetWidth);
        // The buttons of the marked element may hang over this corner: step aside, to their left.
        if (bar && bar.style.display !== 'none') {
            var taken = bar.getBoundingClientRect();
            var aside = taken.left - hoverBar.offsetWidth - 4;
            if (top < taken.bottom && top + hoverBar.offsetHeight > taken.top
                && left < taken.right && left + hoverBar.offsetWidth > taken.left
                && aside >= Math.max(0, rect.left)) {
                left = aside;
            }
        }
        hoverBar.style.top = top + 'px';
        hoverBar.style.left = left + 'px';
    }

    function showHoverBar(list) {
        if (!hoverBar) {
            hoverBar = newBar('astroid-canvas-hoverbar');
        }
        fillBar(hoverBar, list);
        hoverBar.style.display = list.length ? 'flex' : 'none';
        placeHoverBar();
    }

    // ---- the line with a + between two sections: a new section goes there ----

    // The sections of the layout that is edited, as the page shows them from top to bottom.
    function ownSections() {
        var result = [];
        if (!current) {
            return result;
        }
        var nodes = document.querySelectorAll(SELECTOR + '[data-astroid-kind="section"]');
        for (var i = 0; i < nodes.length; i++) {
            var ref = refOf(nodes[i]);
            if (ref.layout === current.layout && ref.layoutType === current.layoutType && ref.path.indexOf('/') === -1 && nodes[i].getBoundingClientRect().height > 0) {
                result.push(nodes[i]);
            }
        }
        return result;
    }

    function hideAdder() {
        addAt = null;
        if (adder) {
            adder.style.display = 'none';
        }
    }

    // The pointer is near the upper edge of a section, or the lower edge of the last one.
    function pointAdder(x, y) {
        if (interactive || (drag && drag.active)) {
            hideAdder();
            return;
        }
        var NEAR = 14;
        var sections = ownSections();
        var found = null;
        // An edge at the rim of the view is drawn a little inside it, so that its + is whole:
        // the pointer is near the edge where it is drawn.
        var shown = function (edge) {
            return Math.min(Math.max(edge, NEAR), window.innerHeight - NEAR);
        };
        for (var i = 0; i < sections.length && !found; i++) {
            var rect = sections[i].getBoundingClientRect();
            if (x < rect.left || x > rect.right) {
                continue;
            }
            if (Math.abs(y - shown(rect.top)) <= NEAR && rect.top > -NEAR && rect.top < window.innerHeight + NEAR) {
                found = { node: sections[i], place: 'before', top: shown(rect.top), left: rect.left, width: rect.width };
            } else if (i === sections.length - 1 && Math.abs(y - shown(rect.bottom)) <= NEAR && rect.bottom > -NEAR && rect.bottom < window.innerHeight + NEAR) {
                found = { node: sections[i], place: 'after', top: shown(rect.bottom), left: rect.left, width: rect.width };
            }
        }
        if (!found) {
            hideAdder();
            return;
        }
        if (!adder) {
            adder = document.createElement('div');
            adder.id = 'astroid-canvas-add';
            var button = document.createElement('button');
            button.type = 'button';
            var svg = document.createElementNS('http://www.w3.org/2000/svg', 'svg');
            svg.setAttribute('viewBox', '0 0 16 16');
            svg.setAttribute('aria-hidden', 'true');
            var shape = document.createElementNS('http://www.w3.org/2000/svg', 'path');
            shape.setAttribute('d', ICONS.add);
            svg.appendChild(shape);
            button.appendChild(svg);
            adder.appendChild(button);
            document.body.appendChild(adder);
        }
        adder.firstChild.title = insertLabel;
        adder.firstChild.setAttribute('aria-label', insertLabel);
        addAt = { node: found.node, place: found.place };
        // Kept inside the view, so the + of the first and of the last section can be reached.
        adder.style.top = found.top + 'px';
        adder.style.left = found.left + 'px';
        adder.style.width = found.width + 'px';
        adder.style.display = 'block';
    }

    // ---- dragging a section, a row or an element to another place of the page ----

    function kindOfNode(node) {
        return node.getAttribute('data-astroid-kind');
    }

    function sameLayout(node, ref) {
        var other = refOf(node);
        return other.layout === ref.layout && other.layoutType === ref.layoutType;
    }

    // The parts of one kind right inside a container (the elements of a column), of the layout
    // that is dragged in.
    function partsIn(container, kind, ref) {
        var nodes = (container || document).querySelectorAll('[data-astroid-kind="' + kind + '"]');
        return Array.prototype.filter.call(nodes, function (node) {
            return sameLayout(node, ref) && node.offsetParent !== null;
        });
    }

    // Where a drop at this point would put the dragged part: { node, place }, or null.
    function dropAt(x, y) {
        if (x < 0 || y < 0) {
            return null;
        }
        var hit = document.elementFromPoint(x, y);
        var holder = { element: 'column', row: 'section' }[drag.kind] || '';
        var node = hit && hit.closest ? hit.closest(SELECTOR) : null;
        var list = null;
        for (; node; node = node.parentElement ? node.parentElement.closest(SELECTOR) : null) {
            if (!sameLayout(node, drag.ref)) {
                continue;
            }
            if (kindOfNode(node) === drag.kind) {
                return near([node], y);
            }
            if (kindOfNode(node) === holder) {
                list = partsIn(node, drag.kind, drag.ref);
                return list.length ? near(list, y) : { node: node, place: 'inside' };
            }
        }
        // Between two sections, or beside the page: the section nearest to the pointer.
        return drag.kind === 'section' ? near(partsIn(null, 'section', drag.ref), y) : null;
    }

    function near(list, y) {
        var best = null;
        var distance = Infinity;
        for (var i = 0; i < list.length; i++) {
            var rect = list[i].getBoundingClientRect();
            var away = y < rect.top ? rect.top - y : (y > rect.bottom ? y - rect.bottom : 0);
            if (away < distance) {
                distance = away;
                best = { node: list[i], place: y < rect.top + rect.height / 2 ? 'before' : 'after' };
            }
        }
        // The part does not move next to itself.
        return best && (!drag.node || (best.node !== drag.node && !drag.node.contains(best.node))) ? best : null;
    }

    function showDrop() {
        if (!dropMark) {
            dropMark = document.createElement('div');
            dropMark.id = 'astroid-canvas-drop';
            document.body.appendChild(dropMark);
        }
        var target = drag ? drag.target : null;
        if (!target || !document.documentElement.contains(target.node)) {
            dropMark.style.display = 'none';
            return;
        }
        var rect = target.node.getBoundingClientRect();
        var inside = target.place === 'inside';
        dropMark.setAttribute('data-place', target.place);
        dropMark.style.display = 'block';
        dropMark.style.left = rect.left + 'px';
        dropMark.style.width = rect.width + 'px';
        dropMark.style.height = (inside ? Math.max(rect.height, 24) : 4) + 'px';
        dropMark.style.top = (inside ? rect.top : (target.place === 'before' ? rect.top : rect.bottom) - 2) + 'px';
    }

    function dragStart() {
        drag.active = true;
        hideAdder();
        hideHoverBar();
        if (drag.node) {
            drag.node.setAttribute('data-astroid-dragged', '');
        }
        document.documentElement.setAttribute('data-astroid-dragging', '');
        if (window.getSelection) {
            window.getSelection().removeAllRanges();
        }
        mark('data-astroid-hover', null);
        if (bar) {
            bar.style.display = 'none';
        }
        dragStep();
    }

    // While the pointer is held near the top or the bottom of the view, the page scrolls.
    function dragStep() {
        if (!drag || !drag.active) {
            return;
        }
        var edge = 60;
        // A drag that starts near an edge (on a sticky header) scrolls only once it came back there.
        if (drag.y >= edge) {
            drag.top = true;
        }
        if (drag.y <= window.innerHeight - edge) {
            drag.bottom = true;
        }
        if (drag.y < edge && drag.top) {
            window.scrollBy(0, -Math.ceil((edge - drag.y) / 4));
        } else if (drag.y > window.innerHeight - edge && drag.bottom) {
            window.scrollBy(0, Math.ceil((drag.y - (window.innerHeight - edge)) / 4));
        }
        drag.target = dropAt(drag.x, drag.y);
        showDrop();
        window.requestAnimationFrame(dragStep);
    }

    function dragEnd(drop) {
        var done = drag;
        drag = null;
        if (!done) {
            return;
        }
        if (done.active && !done.node) {
            // A new element from the builder: the builder knows which.
            document.documentElement.removeAttribute('data-astroid-dragging');
            if (drop && done.target && document.documentElement.contains(done.target.node)) {
                send('dropped', { to: refOf(done.target.node), place: done.target.place });
            }
        } else if (done.active) {
            done.node.removeAttribute('data-astroid-dragged');
            document.documentElement.removeAttribute('data-astroid-dragging');
            // The click that ends the drag selects nothing. A drag given up with Escape ends with
            // the release of the button, which comes later.
            dragged = true;
            if (drop !== null) {
                window.setTimeout(function () {
                    dragged = false;
                }, 0);
            }
            if (drop && done.target && document.documentElement.contains(done.target.node)) {
                send('move', { element: describe(done.node), to: refOf(done.target.node), place: done.target.place });
            }
        }
        showDrop();
        placeBar();
    }

    function listenDrag() {
        window.addEventListener('pointerdown', function (event) {
            var target = event.target && event.target.closest ? event.target : null;
            if (drag || interactive || !target || event.button !== 0 || event.isPrimary === false) {
                return;
            }
            if (editing && editing.node.contains(target)) {
                // The pointer sets the caret and selects text there.
                return;
            }
            var node = null;
            if (target.closest('#astroid-canvas-bar')) {
                node = target.closest('[data-act="drag"]') && selected ? selected.node : null;
            } else if (target.closest('#astroid-canvas-hoverbar')) {
                node = target.closest('[data-act="drag"]') && hoverNode ? hoverNode : null;
            } else if (event.pointerType === 'mouse') {
                // A finger on the page scrolls it: there the handle of the marked part is used.
                node = target.closest(SELECTOR);
            }
            if (!node || kindOfNode(node) === 'column' || !document.documentElement.contains(node)) {
                return;
            }
            drag = { node: node, ref: refOf(node), kind: kindOfNode(node), x: event.clientX, y: event.clientY, fromX: event.clientX, fromY: event.clientY, active: false, target: null };
        }, true);
        window.addEventListener('pointermove', function (event) {
            if (!drag) {
                return;
            }
            drag.x = event.clientX;
            drag.y = event.clientY;
            if (!drag.active && Math.abs(drag.x - drag.fromX) + Math.abs(drag.y - drag.fromY) > 6) {
                dragStart();
            }
            if (drag.active) {
                event.preventDefault();
            }
        }, true);
        window.addEventListener('pointerup', function () {
            if (drag && !drag.node) {
                return;
            }
            if (!drag && dragged) {
                window.setTimeout(function () {
                    dragged = false;
                }, 0);
            }
            dragEnd(true);
        }, true);
        window.addEventListener('pointercancel', function () {
            if (!drag || drag.node) {
                dragEnd(false);
            }
        }, true);
        window.addEventListener('blur', function () {
            if (!drag || drag.node) {
                dragEnd(false);
            }
        });
        window.addEventListener('keydown', function (event) {
            if (drag && event.key === 'Escape') {
                dragEnd(drag.active ? null : false);
            }
        }, true);
        // The browser's own dragging of a picture or a link would take the pointer away.
        window.addEventListener('dragstart', function (event) {
            if (!interactive) {
                event.preventDefault();
            }
        }, true);
    }

    function select(node, scroll, part) {
        var kept = typeof part === 'undefined' && selected && selected.node === node ? selected.part : (part || null);
        selected = node ? { node: node, ref: refOf(node), part: kept } : null;
        mark('data-astroid-selected', node);
        mark('data-astroid-selected-part', node ? kept : null);
        if (node && scroll) {
            bringIntoView(node);
        }
        placeBar();
    }

    // After a refresh the selected element may be a new node, or the same node at a new place.
    function restoreSelection() {
        if (!selected) {
            return;
        }
        select(document.documentElement.contains(selected.node) ? selected.node : find(selected.ref), false);
    }

    // Scripts that arrive through DOMParser never run: put a fresh copy in their place.
    function runScripts(root) {
        var scripts = root.querySelectorAll('script');
        for (var i = 0; i < scripts.length; i++) {
            var old = scripts[i];
            var fresh = document.createElement('script');
            for (var a = 0; a < old.attributes.length; a++) {
                fresh.setAttribute(old.attributes[a].name, old.attributes[a].value);
            }
            fresh.textContent = old.textContent;
            old.parentNode.replaceChild(fresh, old);
        }
    }

    // Bring the style sheets and inline styles of the head in line with the new page.
    function syncStyles(next) {
        var query = 'link[rel~="stylesheet"], style';
        var key = function (node) {
            return node.tagName === 'LINK' ? 'link:' + node.getAttribute('href') : 'style:' + node.textContent;
        };
        var current = {};
        var wanted = {};
        Array.prototype.forEach.call(document.head.querySelectorAll(query), function (node) {
            if (node.id !== 'astroid-canvas-style') {
                current[key(node)] = node;
            }
        });
        Array.prototype.forEach.call(next.head.querySelectorAll(query), function (node) {
            wanted[key(node)] = true;
            if (!current[key(node)]) {
                document.head.appendChild(document.importNode(node, true));
            }
        });
        Object.keys(current).forEach(function (name) {
            if (!wanted[name]) {
                // Leave the old sheet until the new one had time to load, so the page does not flash.
                var node = current[name];
                window.setTimeout(function () {
                    if (node.parentNode) {
                        node.parentNode.removeChild(node);
                    }
                }, node.tagName === 'LINK' ? 400 : 0);
            }
        });
    }

    /**
     * A new element can need a script the page did not load yet, the counter of a Progress bar for
     * one. Load the script files of the new page that are missing here, in their order, then go on.
     */
    function syncScripts(next, then) {
        // The same file with another version in its address is the same script: it must not run twice.
        var fileOf = function (node) {
            return String(node.getAttribute('src') || '').split('#')[0].split('?')[0];
        };
        var have = {};
        Array.prototype.forEach.call(document.querySelectorAll('script[src]'), function (node) {
            have[fileOf(node)] = true;
        });
        var missing = Array.prototype.filter.call(next.querySelectorAll('script[src]'), function (node) {
            var file = fileOf(node);
            if (file === '' || have[file]) {
                return false;
            }
            have[file] = true;
            return true;
        });
        if (!missing.length) {
            then();
            return;
        }
        var left = missing.length;
        var done = function () {
            left--;
            if (left === 0) {
                then();
            }
        };
        missing.forEach(function (old) {
            var fresh = document.createElement('script');
            for (var a = 0; a < old.attributes.length; a++) {
                if (old.attributes[a].name !== 'defer' && old.attributes[a].name !== 'async') {
                    fresh.setAttribute(old.attributes[a].name, old.attributes[a].value);
                }
            }
            // Scripts that are put in run as they arrive, unless they are told to keep their order.
            fresh.async = false;
            fresh.addEventListener('load', done);
            fresh.addEventListener('error', done);
            document.head.appendChild(fresh);
        });
    }

    /**
     * Run the scripts of the page that start the widgets of the sections that were put in. They
     * wait for the page to load, which it has: what they hand to DOMContentLoaded runs right away.
     */
    function runStarters(texts) {
        if (!texts.length) {
            return;
        }
        var waiting = [];
        var listen = document.addEventListener;
        document.addEventListener = function (type, listener) {
            if (type === 'DOMContentLoaded' && typeof listener === 'function') {
                waiting.push(listener);
                return;
            }
            return listen.apply(document, arguments);
        };
        try {
            texts.forEach(function (text) {
                var script = document.createElement('script');
                script.textContent = text;
                document.head.appendChild(script);
                document.head.removeChild(script);
            });
        } finally {
            document.addEventListener = listen;
        }
        waiting.forEach(function (listener) {
            try {
                listener.call(document, new Event('DOMContentLoaded'));
            } catch (error) {
                // A widget that fails to start must not stop the builder.
            }
        });
    }

    // Widgets that start themselves when the page loads are told about the parts that were put in.
    function startWidgets() {
        ['AstroidProgress', 'AstroidPieProgress', 'AstroidTabs', 'AstroidCounter', 'AstroidOsm', 'AstroidSteps', 'AstroidOpeningHours'].forEach(function (name) {
            try {
                if (window[name] && typeof window[name].initAll === 'function') {
                    window[name].initAll();
                }
            } catch (error) {
                // A widget that fails to start must not stop the builder.
            }
        });
        if (window.ScrollTrigger && typeof window.ScrollTrigger.refresh === 'function') {
            try {
                window.ScrollTrigger.refresh();
            } catch (error) {
                // As above.
            }
        }
    }

    // A section that is kept gets the paths of its new place. False when it does not match after all.
    function copyPaths(from, to) {
        var source = [from].concat(Array.prototype.slice.call(from.querySelectorAll(SELECTOR)));
        var target = [to].concat(Array.prototype.slice.call(to.querySelectorAll(SELECTOR)));
        if (source.length !== target.length) {
            return false;
        }
        for (var i = 0; i < source.length; i++) {
            target[i].setAttribute('data-astroid-path', source[i].getAttribute('data-astroid-path'));
        }
        return true;
    }

    /**
     * Parts with an entrance animation come hidden from the server, and the script that shows them
     * only looks at the page when it loads. Show those of a section that was just put in.
     */
    function reveal(node) {
        if (!node.querySelectorAll) {
            return;
        }
        var parts = Array.prototype.slice.call(node.querySelectorAll('[data-animation]'));
        if (node.hasAttribute('data-animation')) {
            parts.push(node);
        }
        parts.forEach(function (part) {
            var targets = [part];
            var inner = part.getAttribute('data-animation-element');
            if (inner) {
                try {
                    targets = targets.concat(Array.prototype.slice.call(part.querySelectorAll(inner)));
                } catch (error) {
                    // Not a selector: only the part itself.
                }
            }
            targets.forEach(function (target) {
                target.style.visibility = 'visible';
            });
        });
    }

    /**
     * Make the sections of the page those of the new document, touching only what changed.
     * Returns the sections that were replaced, or null when the page needs a full reload.
     */
    function apply(next) {
        hideAdder();
        hideHoverBar();
        var oldTop = topLevel(document);
        var newTop = topLevel(next);
        var scripts = pageScripts(next);
        var fresh = snapshotOf(newTop, scripts);
        var changed = [];
        var added = [];
        var starters = [];
        var i;

        if (!oldTop.length || !newTop.length || snapshot === null || snapshot.length !== oldTop.length) {
            return null;
        }
        var parent = oldTop[0].parentNode;
        for (i = 0; i < oldTop.length; i++) {
            // The sections must be siblings, in the order the server sent them.
            if (oldTop[i].parentNode !== parent || oldTop[i].getAttribute('data-astroid-id') !== snapshot[i].id) {
                return null;
            }
        }

        syncStyles(next);

        var fresher = function (index) {
            var copy = document.importNode(newTop[index], true);
            added.push(copy);
            scriptsFor(newTop[index], scripts).forEach(function (text) {
                if (starters.indexOf(text) === -1) {
                    starters.push(text);
                }
            });
            changed.push({ id: fresh[index].id, path: newTop[index].getAttribute('data-astroid-path') });
            return copy;
        };

        if (ids(snapshot).join('\n') === ids(fresh).join('\n')) {
            // Same sections in the same order: replace the ones that differ where they are.
            for (i = 0; i < newTop.length; i++) {
                if (snapshot[i].html !== fresh[i].html || !copyPaths(newTop[i], oldTop[i])) {
                    parent.replaceChild(fresher(i), oldTop[i]);
                }
            }
        } else {
            // Sections were added, removed or moved. Ids tell which is which, unless the layout repeats them.
            var existing = {};
            if (unique(ids(snapshot)) && unique(ids(fresh))) {
                for (i = 0; i < oldTop.length; i++) {
                    existing[snapshot[i].id] = { node: oldTop[i], html: snapshot[i].html };
                }
            }
            var anchor = document.createComment('astroid-canvas');
            parent.insertBefore(anchor, oldTop[0]);
            var fragment = document.createDocumentFragment();
            var kept = [];
            for (i = 0; i < newTop.length; i++) {
                var match = existing[fresh[i].id];
                if (match && match.html === fresh[i].html && copyPaths(newTop[i], match.node)) {
                    kept.push(match.node);
                    fragment.appendChild(match.node);
                } else {
                    fragment.appendChild(fresher(i));
                }
            }
            oldTop.forEach(function (node) {
                if (kept.indexOf(node) === -1 && node.parentNode) {
                    node.parentNode.removeChild(node);
                }
            });
            parent.replaceChild(fragment, anchor);
        }
        syncScripts(next, function () {
            added.forEach(runScripts);
            runStarters(starters);
            added.forEach(reveal);
            startWidgets();
        });

        snapshot = fresh;
        return changed;
    }

    function fetchPage() {
        return window.fetch(window.location.href, { credentials: 'same-origin', cache: 'no-store' })
            .then(function (response) {
                if (!response.ok) {
                    throw new Error('HTTP ' + response.status);
                }
                return response.text();
            })
            .then(function (html) {
                return new DOMParser().parseFromString(html, 'text/html');
            });
    }

    function refresh() {
        if (editing) {
            // The text that is typed would be replaced under the caret. The builder asks again
            // when the editing ended.
            return;
        }
        if (refreshing) {
            queued = true;
            return;
        }
        refreshing = true;
        padKept.concat(colKept).forEach(function (kept) {
            kept.armed = true;
        });
        fetchPage().then(function (next) {
            if (editing) {
                return;
            }
            var changed = apply(next);
            dropKeptPads();
            dropKeptCols();
            if (changed === null) {
                send('updated', { changed: [], reloaded: true });
                window.location.reload();
                return;
            }
            restoreSelection();
            document.dispatchEvent(new CustomEvent('astroid:builder:updated', { detail: { changed: changed } }));
            send('updated', {
                changed: changed,
                reloaded: false,
                elements: Array.prototype.map.call(document.querySelectorAll(SELECTOR), describe)
            });
        }).catch(function (error) {
            send('error', { message: String(error && error.message ? error.message : error) });
        }).then(function () {
            refreshing = false;
            if (queued) {
                queued = false;
                refresh();
            }
        });
    }

    // ---- padding dragged in place ----------------------------------------------------------

    function padOf(node, side) {
        var value = parseFloat(window.getComputedStyle(node)['padding' + (side === 'top' ? 'Top' : 'Bottom')]);
        return isNaN(value) ? 0 : value;
    }

    function hidePads() {
        if (pads) {
            pads.top.style.display = 'none';
            pads.bottom.style.display = 'none';
            pads.label.style.display = 'none';
        }
    }

    function makePads() {
        var make = function (side) {
            var pad = document.createElement('div');
            pad.className = 'astroid-canvas-pad';
            pad.setAttribute('data-side', side);
            document.body.appendChild(pad);
            pad.addEventListener('pointerdown', function (event) { padDown(event, pad, side); });
            pad.addEventListener('pointermove', padMove);
            pad.addEventListener('pointerup', function () { padUp(true); });
            pad.addEventListener('pointercancel', function () { padUp(false); });
            pad.addEventListener('lostpointercapture', function () { padUp(true); });
            pad.addEventListener('mouseenter', function () { if (!padDrag) { padLabel(pad, side, null); } });
            // A double click is meant for the text under the handle.
            pad.addEventListener('dblclick', function (event) {
                event.preventDefault();
                event.stopPropagation();
                hidePads();
                var under = document.elementFromPoint(event.clientX, event.clientY);
                placePads();
                if (under) {
                    askText(under, event.clientX, event.clientY);
                }
            });
            pad.addEventListener('mouseleave', function () { if (!padDrag && pads) { pads.label.style.display = 'none'; } });
            return pad;
        };
        var label = document.createElement('div');
        label.id = 'astroid-canvas-padlabel';
        document.body.appendChild(label);
        pads = { top: make('top'), bottom: make('bottom'), label: label };
    }

    function padLabel(pad, side, value) {
        var node = selected ? selected.node : null;
        if (!pads || !node) {
            return;
        }
        var shown = value === null ? Math.round(padOf(node, side)) : value;
        pads.label.textContent = (pads.names && pads.names[side] ? pads.names[side] + ': ' : '') + shown + 'px';
        pads.label.style.display = 'block';
        var rect = pad.getBoundingClientRect();
        // The grip and the label are a quarter in: the middle belongs to the + between two sections.
        pads.label.style.left = Math.max(0, rect.left + rect.width / 4 - pads.label.offsetWidth / 2) + 'px';
        // Inside the padding when there is room, or else outside the part: not on its content.
        var high = pads.label.offsetHeight;
        var top = rect.height >= high + 4 ? rect.top + (rect.height - high) / 2 : (side === 'top' ? rect.top - high - 2 : rect.bottom + 2);
        pads.label.style.top = Math.max(0, Math.min(top, window.innerHeight - pads.label.offsetHeight)) + 'px';
    }

    // The handles lie over the padding of the marked part, at its upper and its lower edge.
    function placePads() {
        var node = selected ? selected.node : null;
        if (!padOn || !node || interactive || editing || (drag && drag.active) || !document.documentElement.contains(node)) {
            hidePads();
            return;
        }
        var rect = node.getBoundingClientRect();
        // A place holder of the builder has a padding of its own that no setting changes.
        if (rect.width === 0 || rect.height < 24 || node.hasAttribute('data-astroid-blank') || node.hasAttribute('data-astroid-empty')) {
            hidePads();
            return;
        }
        if (!pads) {
            makePads();
        }
        // Styles of a refreshed page can arrive after its parts: the handles follow the size.
        if (padSeen !== node && typeof ResizeObserver !== 'undefined') {
            if (!padWatch) {
                padWatch = new ResizeObserver(placeLater);
            }
            padWatch.disconnect();
            padWatch.observe(node);
            padSeen = node;
        }
        ['top', 'bottom'].forEach(function (side) {
            var pad = pads[side];
            var size = Math.max(6, Math.min(padOf(node, side), rect.height / 2 - 2));
            pad.style.display = 'block';
            pad.style.left = rect.left + 'px';
            pad.style.width = rect.width + 'px';
            pad.style.height = size + 'px';
            pad.style.top = (side === 'top' ? rect.top : rect.bottom - size) + 'px';
        });
        if (padDrag) {
            padLabel(pads[padDrag.side], padDrag.side, padDrag.value);
        }
    }

    function padDown(event, pad, side) {
        var node = selected ? selected.node : null;
        if (padDrag || !node || event.button !== 0 || event.isPrimary === false) {
            return;
        }
        event.preventDefault();
        event.stopPropagation();
        var start = Math.round(padOf(node, side));
        padDrag = { node: node, side: side, pad: pad, from: event.clientY, start: start, value: start, id: event.pointerId };
        try {
            pad.setPointerCapture(event.pointerId);
        } catch (error) {
            // Without the capture the drag ends when the pointer leaves the handle.
        }
        pad.setAttribute('data-on', '');
        document.documentElement.setAttribute('data-astroid-padding', '');
        hideHoverBar();
        hideAdder();
        padLabel(pad, side, start);
    }

    function padMove(event) {
        if (!padDrag || event.pointerId !== padDrag.id) {
            return;
        }
        // Both handles follow the pointer downwards: the upper one makes room over the content,
        // the lower one under it.
        var value = Math.max(0, Math.round(padDrag.start + (event.clientY - padDrag.from)));
        if (value === padDrag.value) {
            return;
        }
        padDrag.value = value;
        padDrag.node.style.setProperty('padding-' + padDrag.side, value + 'px', 'important');
        placeBar();
    }

    function padUp(keep) {
        var done = padDrag;
        if (!done) {
            return;
        }
        padDrag = null;
        done.pad.removeAttribute('data-on');
        document.documentElement.removeAttribute('data-astroid-padding');
        if (pads) {
            pads.label.style.display = 'none';
        }
        if (!keep || done.value === done.start) {
            done.node.style.removeProperty('padding-' + done.side);
        } else {
            // The dragged value stays on the part until the page was rendered with it.
            padKept.push({ node: done.node, side: done.side, value: done.value, armed: false, tries: 0 });
            var style = window.getComputedStyle(done.node);
            send('spacing', {
                element: describe(done.node),
                side: done.side,
                value: done.value,
                width: window.innerWidth,
                now: { top: parseFloat(style.paddingTop) || 0, right: parseFloat(style.paddingRight) || 0, bottom: parseFloat(style.paddingBottom) || 0, left: parseFloat(style.paddingLeft) || 0 }
            });
        }
        placeBar();
    }

    // After a refresh that started after the drag, the page has the padding from the server.
    // The styles of the refreshed page may still be loading: the dragged value is taken off only
    // when the page shows it by itself, or after a moment when it never does.
    function dropKeptPads() {
        var again = false;
        padKept = padKept.filter(function (kept) {
            if (!kept.armed) {
                return true;
            }
            if (!document.documentElement.contains(kept.node)) {
                return false;
            }
            var name = 'padding-' + kept.side;
            kept.node.style.removeProperty(name);
            if (Math.round(padOf(kept.node, kept.side)) === kept.value || kept.tries >= 15) {
                return false;
            }
            kept.tries++;
            kept.node.style.setProperty(name, kept.value + 'px', 'important');
            again = true;
            return true;
        });
        if (again) {
            setTimeout(dropKeptPads, 100);
        } else {
            placeLater();
        }
    }

    // ---- columns made wider and narrower ---------------------------------------------------

    function hideCols() {
        colBars.forEach(function (bar) {
            bar.style.display = 'none';
        });
    }

    // The row the marked part belongs to: the row itself, a column or an element in it.
    function rowOfSelected() {
        var node = selected ? selected.node : null;
        if (!node || kindOfNode(node) === 'section') {
            return null;
        }
        var row = kindOfNode(node) === 'row' ? node : node.closest('[data-astroid-kind="row"]');
        return row && sameLayout(row, selected.ref) ? row : null;
    }

    function columnsOf(row) {
        var path = row.getAttribute('data-astroid-path');
        return partsIn(row, 'column', refOf(row)).filter(function (column) {
            var own = column.getAttribute('data-astroid-path') || '';
            return own.slice(0, own.lastIndexOf('/')) === path;
        });
    }

    function twelfths(column, row) {
        var width = row.getBoundingClientRect().width;
        return width > 0 ? Math.max(1, Math.min(12, Math.round(column.getBoundingClientRect().width / width * 12))) : 12;
    }

    function colBar(index) {
        while (colBars.length <= index) {
            var bar = document.createElement('div');
            bar.className = 'astroid-canvas-col';
            document.body.appendChild(bar);
            bar.addEventListener('pointerdown', colDown);
            bar.addEventListener('pointermove', colMove);
            bar.addEventListener('pointerup', function () { colUp(true); });
            bar.addEventListener('pointercancel', function () { colUp(false); });
            bar.addEventListener('lostpointercapture', function () { colUp(true); });
            colBars.push(bar);
        }
        return colBars[index];
    }

    // A handle lies on the border between two columns that stand side by side.
    function placeCols() {
        var row = colsOn && !interactive && !editing && !(drag && drag.active) ? rowOfSelected() : null;
        if (!row || !document.documentElement.contains(row)) {
            hideCols();
            return;
        }
        var columns = columnsOf(row);
        var used = 0;
        var rtl = window.getComputedStyle(row).direction === 'rtl';
        for (var i = 0; i + 1 < columns.length; i++) {
            var one = columns[i].getBoundingClientRect();
            var two = columns[i + 1].getBoundingClientRect();
            if (one.height === 0 || two.height === 0 || Math.abs(one.top - two.top) > 2) {
                continue;
            }
            var bar = colBar(used++);
            var top = Math.max(0, Math.min(one.top, two.top));
            var bottom = Math.min(window.innerHeight, Math.max(one.bottom, two.bottom));
            if (bottom - top < 12) {
                used--;
                continue;
            }
            bar.style.display = 'block';
            bar.style.left = (rtl ? one.left : one.right) + 'px';
            bar.style.top = top + 'px';
            bar.style.height = (bottom - top) + 'px';
            bar.colLeft = columns[i];
            bar.colRight = columns[i + 1];
            bar.colRow = row;
            bar.colRtl = rtl;
        }
        for (var j = used; j < colBars.length; j++) {
            if (!colDrag || colDrag.bar !== colBars[j]) {
                colBars[j].style.display = 'none';
            }
        }
    }

    function colWidth(node, size) {
        var share = (size / 12 * 100) + '%';
        node.style.setProperty('flex', '0 0 ' + share, 'important');
        node.style.setProperty('width', share, 'important');
        node.style.setProperty('max-width', share, 'important');
    }

    function colFree(node) {
        node.style.removeProperty('flex');
        node.style.removeProperty('width');
        node.style.removeProperty('max-width');
    }

    function colTell() {
        if (!colDrag) {
            return;
        }
        if (!colLabel) {
            colLabel = document.createElement('div');
            colLabel.id = 'astroid-canvas-collabel';
            document.body.appendChild(colLabel);
        }
        colLabel.textContent = (colDrag.a + colDrag.delta) + ' | ' + (colDrag.b - colDrag.delta);
        colLabel.style.display = 'block';
        var rect = colDrag.bar.getBoundingClientRect();
        colLabel.style.left = Math.max(0, rect.left + rect.width / 2 - colLabel.offsetWidth / 2) + 'px';
        colLabel.style.top = Math.max(0, Math.min(window.innerHeight - colLabel.offsetHeight, rect.top + 6)) + 'px';
    }

    function colDown(event) {
        var bar = event.currentTarget;
        if (colDrag || event.button !== 0 || event.isPrimary === false || !bar.colLeft || !document.documentElement.contains(bar.colLeft)) {
            return;
        }
        event.preventDefault();
        event.stopPropagation();
        var width = bar.colRow.getBoundingClientRect().width;
        colDrag = { bar: bar, left: bar.colLeft, right: bar.colRight, from: event.clientX, unit: width / 12, rtl: bar.colRtl, a: twelfths(bar.colLeft, bar.colRow), b: twelfths(bar.colRight, bar.colRow), delta: 0, id: event.pointerId };
        try {
            bar.setPointerCapture(event.pointerId);
        } catch (error) {
            // Without the capture the drag ends when the pointer leaves the handle.
        }
        bar.setAttribute('data-on', '');
        document.documentElement.setAttribute('data-astroid-colsizing', '');
        hideHoverBar();
        hideAdder();
        hidePads();
        colTell();
    }

    function colMove(event) {
        if (!colDrag || event.pointerId !== colDrag.id || colDrag.unit <= 0) {
            return;
        }
        var moved = (event.clientX - colDrag.from) * (colDrag.rtl ? -1 : 1);
        var delta = Math.round(moved / colDrag.unit);
        delta = Math.max(1 - colDrag.a, Math.min(colDrag.b - 1, delta));
        if (delta === colDrag.delta) {
            return;
        }
        colDrag.delta = delta;
        if (delta === 0) {
            colFree(colDrag.left);
            colFree(colDrag.right);
        } else {
            colWidth(colDrag.left, colDrag.a + delta);
            colWidth(colDrag.right, colDrag.b - delta);
        }
        var edge = colDrag.left.getBoundingClientRect();
        colDrag.bar.style.left = (colDrag.rtl ? edge.left : edge.right) + 'px';
        colTell();
        placeSoon();
    }

    function colUp(keep) {
        var done = colDrag;
        if (!done) {
            return;
        }
        colDrag = null;
        done.bar.removeAttribute('data-on');
        document.documentElement.removeAttribute('data-astroid-colsizing');
        if (colLabel) {
            colLabel.style.display = 'none';
        }
        if (!keep || done.delta === 0) {
            colFree(done.left);
            colFree(done.right);
        } else {
            // The dragged widths stay until the page was rendered with them.
            colKept.push({ node: done.left, armed: false }, { node: done.right, armed: false });
            send('colsize', { element: describe(done.left), delta: done.delta });
        }
        placeBar();
    }

    function dropKeptCols() {
        colKept = colKept.filter(function (kept) {
            if (!kept.armed) {
                return true;
            }
            if (document.documentElement.contains(kept.node)) {
                colFree(kept.node);
            }
            return false;
        });
    }

    // ---- text typed in place ----------------------------------------------------------------

    // HTML as the browser writes it back, so that a stored text and a part of the page compare.
    function normalHtml(html) {
        var box = document.createElement('template');
        box.innerHTML = String(html);
        return box.innerHTML.replace(/\s+/g, ' ').trim();
    }

    function fieldShownBy(node, fields) {
        if (node.closest('.astroid-canvas-bar') || node.hasAttribute('data-astroid-empty') || node.hasAttribute('data-astroid-blank')) {
            return null;
        }
        var html = normalHtml(node.innerHTML);
        for (var i = 0; i < fields.length; i++) {
            if (fields[i].html === html) {
                return fields[i];
            }
        }
        return null;
    }

    // The part of the element that shows one of its text fields exactly as it is stored: the
    // widest one around the double click, or else the first one in the element.
    function editablePart(ask, fields) {
        var found = null;
        var field;
        for (var up = ask.target; up && ask.node.contains(up); up = up.parentElement) {
            field = fieldShownBy(up, fields);
            if (field) {
                found = { node: up, field: field };
            }
        }
        if (found) {
            return found;
        }
        var inside = ask.node.querySelectorAll('*');
        for (var i = 0; i < fields.length && inside.length <= 500; i++) {
            for (var j = 0; j < inside.length; j++) {
                if (fieldShownBy(inside[j], [fields[i]])) {
                    return { node: inside[j], field: fields[i] };
                }
            }
        }
        return null;
    }

    function textFields(list) {
        var fields = [];
        list.forEach(function (field) {
            if (field && typeof field.name === 'string' && typeof field.value === 'string') {
                var html = normalHtml(field.value);
                if (html !== '') {
                    fields.push({ name: field.name, html: html, rich: field.rich === true });
                }
            }
        });
        return fields;
    }

    function editedValue(edit) {
        if (edit.rich) {
            return edit.node.innerHTML.trim();
        }
        return edit.node.textContent.replace(/\s*[\r\n]+\s*/g, ' ').replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;');
    }

    function sendEdit(edit, done, cancel) {
        var value = cancel ? '' : editedValue(edit);
        if (!done && value === edit.last) {
            return;
        }
        edit.last = value;
        var element = describe(edit.host);
        send('inline', { element: element, name: edit.name, value: value, done: done === true, cancel: cancel === true });
    }

    function caretAt(node, x, y) {
        var selection = window.getSelection();
        if (!selection) {
            return;
        }
        if (selection.rangeCount && !selection.isCollapsed && node.contains(selection.anchorNode) && node.contains(selection.focusNode)) {
            // The double click selected a word: it stays selected.
            return;
        }
        var range = null;
        if (document.caretPositionFromPoint) {
            var at = document.caretPositionFromPoint(x, y);
            if (at && node.contains(at.offsetNode)) {
                range = document.createRange();
                range.setStart(at.offsetNode, at.offset);
            }
        } else if (document.caretRangeFromPoint) {
            range = document.caretRangeFromPoint(x, y);
            if (range && !node.contains(range.startContainer)) {
                range = null;
            }
        }
        if (!range) {
            range = document.createRange();
            range.selectNodeContents(node);
            range.collapse(false);
        }
        range.collapse(true);
        selection.removeAllRanges();
        selection.addRange(range);
    }

    function onEditInput() {
        if (!editing) {
            return;
        }
        var edit = editing;
        clearTimeout(edit.timer);
        edit.timer = setTimeout(function () {
            edit.timer = null;
            if (editing === edit) {
                sendEdit(edit, false, false);
            }
        }, 250);
        placeLater();
    }

    function onEditPaste(event) {
        // Text only: what comes from another page or a text program brings its own markup.
        event.preventDefault();
        var text = event.clipboardData ? event.clipboardData.getData('text/plain') : '';
        if (editing && !editing.rich) {
            text = text.replace(/\s*[\r\n]+\s*/g, ' ');
        }
        if (text !== '') {
            document.execCommand('insertText', false, text);
        }
    }

    function onEditDrop(event) {
        event.preventDefault();
    }

    function onEditBlur() {
        stopEditing(true);
    }

    function startEditing(data) {
        var ask = asked;
        asked = null;
        if (!ask || editing || interactive || !Array.isArray(data.fields) || !document.documentElement.contains(ask.node)) {
            return;
        }
        var ref = refOf(ask.node);
        if (ref.path !== data.path || ref.layout !== String(data.layout || '') || ref.layoutType !== String(data.layoutType || '')) {
            return;
        }
        var part = editablePart(ask, textFields(data.fields));
        if (!part) {
            return;
        }
        var node = part.node;
        var rich = part.field.rich || node.children.length > 0;
        editing = { node: node, host: ask.node, ref: ref, name: part.field.name, before: node.innerHTML, had: node.getAttribute('contenteditable'), rich: rich, timer: null, last: null };
        editing.last = editedValue(editing);
        node.setAttribute('contenteditable', rich ? 'true' : 'plaintext-only');
        if (!rich && node.contentEditable !== 'plaintext-only') {
            // An older browser: it would take markup too, but none can be made here without
            // pasting, and what is pasted comes in as text.
            node.setAttribute('contenteditable', 'true');
        }
        node.setAttribute('data-astroid-editing', '');
        node.setAttribute('spellcheck', 'false');
        try {
            document.execCommand('defaultParagraphSeparator', false, 'p');
        } catch (error) {
            // The browser keeps its own way of starting a paragraph.
        }
        hideHoverBar();
        hideAdder();
        node.addEventListener('input', onEditInput);
        node.addEventListener('paste', onEditPaste);
        node.addEventListener('drop', onEditDrop);
        node.addEventListener('blur', onEditBlur);
        node.focus({ preventScroll: true });
        caretAt(node, ask.x, ask.y);
    }

    // keep: false puts the text back as it was (Escape).
    function stopEditing(keep) {
        var edit = editing;
        if (!edit) {
            return;
        }
        clearTimeout(edit.timer);
        var node = edit.node;
        node.removeEventListener('input', onEditInput);
        node.removeEventListener('paste', onEditPaste);
        node.removeEventListener('drop', onEditDrop);
        node.removeEventListener('blur', onEditBlur);
        if (!keep) {
            node.innerHTML = edit.before;
        }
        sendEdit(edit, true, !keep);
        editing = null;
        if (edit.had === null) {
            node.removeAttribute('contenteditable');
        } else {
            node.setAttribute('contenteditable', edit.had);
        }
        node.removeAttribute('data-astroid-editing');
        node.removeAttribute('spellcheck');
        if (document.activeElement === node) {
            node.blur();
        }
        var selection = window.getSelection();
        if (selection) {
            selection.removeAllRanges();
        }
        placeLater();
    }

    // Ask the builder for the text fields of the element at target. False: nothing to ask.
    function askText(target, x, y) {
        if (interactive || editing || !target.closest || target.closest('.astroid-canvas-bar, .astroid-canvas-pad, #astroid-canvas-add')) {
            return false;
        }
        var node = target.closest(SELECTOR);
        if (!node || kindOfNode(node) !== 'element') {
            return false;
        }
        asked = { node: node, target: target, x: x, y: y };
        send('edittext', { element: describe(node) });
        return true;
    }

    function listenEdit() {
        window.addEventListener('dblclick', function (event) {
            var target = event.target && event.target.closest ? event.target : null;
            if (target && askText(target, event.clientX, event.clientY)) {
                event.preventDefault();
                event.stopPropagation();
            }
        }, true);
        window.addEventListener('keydown', function (event) {
            if (!editing || !event.target || !editing.node.contains(event.target)) {
                return;
            }
            // The keys are for the text, not for the scripts of the page.
            event.stopPropagation();
            if (event.key === 'Escape') {
                event.preventDefault();
                stopEditing(false);
            } else if (event.key === 'Enter' && !editing.rich && !event.isComposing) {
                event.preventDefault();
                stopEditing(true);
            } else if (editing.rich && (event.ctrlKey || event.metaKey) && !event.altKey && !event.shiftKey) {
                // Bold, italic, underlined: not every browser does these by itself here.
                var command = { b: 'bold', i: 'italic', u: 'underline' }[(event.key || '').toLowerCase()];
                if (command) {
                    event.preventDefault();
                    document.execCommand(command, false, null);
                    onEditInput();
                }
            }
        }, true);
    }

    function listen() {
        var hover = function (node) {
            // While the page is used and not edited, nothing is pointed out.
            if (interactive || editing) {
                node = null;
            }
            if (node !== hoverNode) {
                hoverNode = node;
                hideHoverBar();
                mark('data-astroid-hover', node);
                send('hover', { element: describe(node) });
            }
        };
        document.addEventListener('mouseover', function (event) {
            if (event.target.closest && event.target.closest('.astroid-canvas-bar, #astroid-canvas-add')) {
                return;
            }
            hover(drag && drag.active ? null : (event.target.closest ? event.target.closest(SELECTOR) : null));
        });
        document.documentElement.addEventListener('mouseleave', function () {
            hover(null);
            hideAdder();
        });
        document.addEventListener('mousemove', function (event) {
            // On the button, any part of it, the line stays as it is.
            if (adder && event.target && adder.contains(event.target)) {
                return;
            }
            if (editing || padDrag || colDrag) {
                return;
            }
            pointAdder(event.clientX, event.clientY);
        });
        window.addEventListener('scroll', hideAdder, { passive: true, capture: true });
        window.addEventListener('scroll', placeHoverBar, { passive: true, capture: true });
        window.addEventListener('resize', placeHoverBar);
        // The page is a canvas while it is edited: clicks select, they do not navigate or submit.
        // The listener is on the window so that it runs before the capturing listeners scripts of
        // the page put on the document (Bootstrap's toggles), which a listener there cannot stop.
        window.addEventListener('click', function (event) {
            var target = event.target && event.target.closest ? event.target : null;
            var act = target ? target.closest('#astroid-canvas-bar button') : null;
            if (dragged) {
                event.preventDefault();
                event.stopPropagation();
                return;
            }
            if (editing) {
                if (target && editing.node.contains(target)) {
                    // A click in the text that is typed: no link is followed, nothing is selected.
                    event.preventDefault();
                    event.stopPropagation();
                    return;
                }
                stopEditing(true);
            }
            if (target && target.closest('#astroid-canvas-hoverbar')) {
                var press = target.closest('#astroid-canvas-hoverbar button');
                event.preventDefault();
                event.stopPropagation();
                if (press && !press.disabled && press.getAttribute('data-act') !== 'drag' && hoverNode && document.documentElement.contains(hoverNode)) {
                    send('action', { name: press.getAttribute('data-act'), element: describe(hoverNode), hover: true });
                    hideHoverBar();
                }
                return;
            }
            if (target && target.closest('#astroid-canvas-add')) {
                event.preventDefault();
                event.stopPropagation();
                if (addAt && document.documentElement.contains(addAt.node)) {
                    send('insert', { element: describe(addAt.node), place: addAt.place });
                }
                hideAdder();
                return;
            }
            if (target && target.closest('#astroid-canvas-bar')) {
                event.preventDefault();
                event.stopPropagation();
                if (act && !act.disabled && selected && act.getAttribute('data-act') !== 'drag') {
                    send('action', { name: act.getAttribute('data-act'), element: describe(selected.node) });
                }
                return;
            }
            if (interactive) {
                var link = target ? target.closest('a[href]') : null;
                if (link && (link.getAttribute('href') || '').charAt(0) !== '#') {
                    event.preventDefault();
                    // A link to another page of the site shows that page in the builder.
                    var page = pageOf(link);
                    if (page) {
                        leave(page);
                    }
                }
                return;
            }
            var node = target ? target.closest(SELECTOR) : null;
            event.preventDefault();
            event.stopPropagation();
            if (node && target.closest('[data-astroid-empty]') && kindOfNode(node) === 'column') {
                // The place holder of an empty column: add an element there.
                send('action', { name: 'add', element: describe(node) });
                return;
            }
            if (node) {
                select(node, false, fixedPart(target, node));
                send('select', { element: describe(node) });
            }
        }, true);
        window.addEventListener('resize', placeLater);
        window.addEventListener('scroll', placeLater, { passive: true, capture: true });
        document.addEventListener('transitionend', placeSoon, true);
        document.addEventListener('animationend', placeSoon, true);
        window.addEventListener('load', placeBar);
        window.addEventListener('submit', function (event) {
            event.preventDefault();
        }, true);
        // Undo and redo belong to the builder, also while the pointer is over the page.
        window.addEventListener('keydown', function (event) {
            var key = (event.key || '').toLowerCase();
            var target = event.target;
            if (interactive || event.altKey || !(event.ctrlKey || event.metaKey) || (key !== 'z' && key !== 'y')) {
                return;
            }
            if (target && (target.isContentEditable || /^(input|textarea|select)$/i.test(target.tagName || ''))) {
                return;
            }
            event.preventDefault();
            send('shortcut', { name: key === 'y' || event.shiftKey ? 'redo' : 'undo' });
        }, true);

        window.addEventListener('message', function (event) {
            var data = event.data;
            if (event.origin !== ORIGIN || event.source !== window.parent || !data || data.source !== 'astroid-builder') {
                return;
            }
            if (data.type === 'refresh') {
                refresh();
            } else if (data.type === 'select') {
                tools = Array.isArray(data.tools) ? data.tools : [];
                current = { layout: String(data.layout || ''), layoutType: String(data.layoutType || '') };
                insertLabel = typeof data.insertLabel === 'string' ? data.insertLabel : insertLabel;
                padOn = data.padding === true;
                colsOn = data.columns === true;
                if (pads || padOn) {
                    if (!pads) {
                        makePads();
                    }
                    pads.names = data.paddingNames && typeof data.paddingNames === 'object' ? { top: String(data.paddingNames.top || ''), bottom: String(data.paddingNames.bottom || '') } : pads.names;
                }
                select(find(data), data.scroll !== false);
                drawBar();
                placeHoverBar();
                if (selected && Array.isArray(data.fields) && !editing) {
                    send('cantype', { element: describe(selected.node), can: editablePart({ node: selected.node, target: selected.node }, textFields(data.fields)) !== null });
                }
            } else if (data.type === 'hovertools') {
                var over = hoverNode ? refOf(hoverNode) : null;
                if (over && !interactive && !(drag && drag.active) && over.path === data.path && over.layout === String(data.layout || '') && over.layoutType === String(data.layoutType || '')) {
                    showHoverBar(Array.isArray(data.tools) ? data.tools : []);
                }
            } else if (data.type === 'show') {
                var shown = find(data);
                if (shown) {
                    bringIntoView(shown);
                }
            } else if (data.type === 'interact') {
                stopEditing(true);
                interactive = data.enabled === true;
                if (interactive) {
                    document.documentElement.setAttribute('data-astroid-interact', '');
                } else {
                    document.documentElement.removeAttribute('data-astroid-interact');
                }
                hideAdder();
                hideHoverBar();
                placeBar();
            } else if (data.type === 'dragover') {
                if (interactive || (drag && drag.node)) {
                    return;
                }
                if (!drag) {
                    drag = { node: null, ref: { layout: String(data.layout || ''), layoutType: String(data.layoutType || '') }, kind: 'element', x: -1, y: -1, active: false, target: null };
                }
                drag.x = typeof data.x === 'number' ? data.x : -1;
                drag.y = typeof data.y === 'number' ? data.y : -1;
                if (drag.x < 0) {
                    // Beside the page nothing scrolls.
                    drag.y = window.innerHeight / 2;
                }
                if (!drag.active) {
                    dragStart();
                }
            } else if (data.type === 'dragend') {
                if (drag && !drag.node) {
                    dragEnd(data.drop === true);
                }
            } else if (data.type === 'open') {
                var next = typeof data.url === 'string' ? inBuilder(data.url) : null;
                if (next) {
                    leave(next);
                }
            } else if (data.type === 'reload') {
                window.location.reload();
            } else if (data.type === 'inline') {
                startEditing(data);
            }
        });
    }

    // The address of another page of this site in builder mode, or null when a link leads
    // elsewhere: to another site, the administrator, a file or a new window.
    function inBuilder(address) {
        var here = new URL(window.location.href);
        var url;
        try {
            url = new URL(address, here);
        } catch (error) {
            return null;
        }
        if (url.origin !== here.origin || !/^https?:$/.test(url.protocol)) {
            return null;
        }
        // Another application may live on the same host: stay inside the folder of this site.
        var root = siteRoot();
        if (root === null || (url.pathname + '/').indexOf(root) !== 0) {
            return null;
        }
        if (/\/administrator(\/|$)/.test(url.pathname) || /\/api(\/|$)/.test(url.pathname)) {
            return null;
        }
        if (/\.(?!html?$|php$)[a-z0-9]{2,5}$/i.test(url.pathname)) {
            return null;
        }
        if (/(^|[.=])(logout|login|remind|reset)\b/i.test(url.searchParams.get('task') || '')) {
            return null;
        }
        url.searchParams.set('astroid_builder', here.searchParams.get('astroid_builder') || '');
        if (here.searchParams.get('templateStyle') && !url.searchParams.get('templateStyle')) {
            url.searchParams.set('templateStyle', here.searchParams.get('templateStyle'));
        }
        return url.href;
    }

    // The folder of the site, as the server gives it ("/" or "/folder/"). Without it no other
    // page is opened.
    var rootPath;
    function siteRoot() {
        if (typeof rootPath !== 'undefined') {
            return rootPath;
        }
        rootPath = null;
        var blocks = document.querySelectorAll('script.joomla-script-options[type="application/json"]');
        for (var i = 0; i < blocks.length; i++) {
            try {
                var options = JSON.parse(blocks[i].textContent || '{}')['astroid.builder'];
                if (options && typeof options.root === 'string' && options.root.charAt(0) === '/') {
                    rootPath = options.root.replace(/\/*$/, '/');
                }
            } catch (error) {
                // not the block that is looked for
            }
        }
        return rootPath;
    }

    function leave(address) {
        send('leaving', { url: address });
        window.location.assign(address);
    }

    function pageOf(link) {
        if (link.hasAttribute('download') || (link.target && link.target !== '_self')) {
            return null;
        }
        return inBuilder(link.href);
    }

    function start() {
        addStyles();
        listen();
        listenDrag();
        listenEdit();
        var elements = Array.prototype.map.call(document.querySelectorAll(SELECTOR), describe);
        // The page as the server sent it is the baseline the next refresh is compared with.
        fetchPage().then(function (page) {
            snapshot = snapshotOf(topLevel(page), pageScripts(page));
        }).catch(function () {
            snapshot = null;
        }).then(function () {
            send('ready', { elements: elements, url: window.location.href, title: document.title });
        });
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', start);
    } else {
        start();
    }
})();
