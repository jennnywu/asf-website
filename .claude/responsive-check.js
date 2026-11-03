// Local testing helper (not part of the theme): loads a page at a given width and reports
// layout problems (sideways scroll, content off-screen, clipped text, broken images,
// script errors, tiny text, small tap targets). Served at /preview/.claude/responsive-check.js
window.asfResponsive = function (src, width, height) {
  return new Promise((resolve) => {
    const f = document.createElement('iframe');
    f.style.cssText = 'position:fixed;left:0;top:0;width:' + width + 'px;height:' + (height || 900) + 'px;border:0;opacity:0.01;pointer-events:none;z-index:-1';
    const errors = [];
    f.onload = () => {
      const w = f.contentWindow, d = f.contentDocument;
      w.addEventListener('error', (e) => errors.push(e.message));
      setTimeout(() => {
        const vw = w.innerWidth;
        const out = { width, pageScroll: d.documentElement.scrollWidth > vw ? d.documentElement.scrollWidth : 0, offscreen: [], clipped: [], broken: [], tinyText: [], smallTargets: [], errors, nav: '' };
        const name = (el) => el.tagName.toLowerCase() + (el.id ? '#' + el.id : '') + '.' + [...el.classList].filter((c) => !/^(wp-|is-|has-)/.test(c)).slice(0, 2).join('.') + ' "' + (el.textContent || '').trim().replace(/\s+/g, ' ').slice(0, 30) + '"';
        const insideScroller = (el) => { for (let p = el.parentElement; p && p !== d.body; p = p.parentElement) { const ox = w.getComputedStyle(p).overflowX; if (ox === 'auto' || ox === 'scroll' || ox === 'hidden') return true; } return false; };
        const hiddenNav = (el) => !!el.closest('#site-nav:not(.open), #nav-overlay, #pw-gate, #wpadminbar, .lightbox, [class*="lightbox"]');
        const visible = (el) => { const r = el.getBoundingClientRect(); const cs = w.getComputedStyle(el); return r.width > 0 && r.height > 0 && cs.visibility !== 'hidden' && cs.opacity !== '0'; };
        d.querySelectorAll('body *').forEach((el) => {
          if (hiddenNav(el) || !visible(el)) return;
          const r = el.getBoundingClientRect();
          const cs = w.getComputedStyle(el);
          if ((r.right > vw + 1 || r.left < -1) && !insideScroller(el) && cs.position !== 'fixed') out.offscreen.push(name(el) + ' [' + Math.round(r.left) + '..' + Math.round(r.right) + ']');
          if ((cs.overflowX === 'hidden' || cs.textOverflow === 'ellipsis') && el.scrollWidth > el.clientWidth + 2 && el.textContent.trim() && !el.querySelector('img,iframe') && el.children.length < 3) out.clipped.push(name(el));
          const ownText = [...el.childNodes].some((n) => n.nodeType === 3 && n.textContent.trim());
          if (ownText && parseFloat(cs.fontSize) < 10) out.tinyText.push(name(el) + ' ' + cs.fontSize);
          if ((el.tagName === 'A' || el.tagName === 'BUTTON' || el.tagName === 'SUMMARY') && !el.closest('p,li,td') && (r.height < 32 || r.width < 32) && width <= 1024) out.smallTargets.push(name(el) + ' ' + Math.round(r.width) + 'x' + Math.round(r.height));
        });
        d.querySelectorAll('img').forEach((i) => { if (i.complete && i.naturalWidth === 0 && i.getAttribute('src')) out.broken.push(i.getAttribute('src').split('/').pop()); });
        const topbar = d.querySelector('.mobile-topbar'), nav = d.getElementById('site-nav');
        out.nav = 'topbar ' + (topbar ? w.getComputedStyle(topbar).display : '-') + ', sidebar ' + (nav ? Math.round(nav.getBoundingClientRect().left) : '-');
        ['offscreen', 'clipped', 'tinyText', 'smallTargets'].forEach((k) => { out[k] = [...new Set(out[k])].slice(0, 12); });
        f.remove();
        resolve(out);
      }, 2500);
    };
    f.src = src;
    document.body.appendChild(f);
  });
};

window.ASF_PAGES = ['/', '/birthday/', '/our-facility/', '/xcel/', '/competitive-team/', '/benefits/', '/location-contact/', '/coaching-team/', '/gallery/', '/which-program/', '/camp/', '/recreational-classes/'];
window.ASF_WIDTHS = [320, 375, 414, 768, 820, 1024, 1025, 1280];

// Runs everything in the background; read window.__resp when window.__respDone
window.asfResponsiveAll = function (pages, widths) {
  window.__resp = {}; window.__respDone = false;
  (async () => {
    for (const p of pages) {
      for (const wd of widths) {
        const r = await asfResponsive(p, wd, wd <= 414 ? 800 : 1000);
        const issues = ['offscreen', 'clipped', 'broken', 'tinyText', 'smallTargets', 'errors'].filter((k) => r[k].length).map((k) => k + ':' + r[k].length);
        if (r.pageScroll) issues.unshift('PAGE SCROLLS SIDEWAYS ' + r.pageScroll);
        window.__resp[p + ' @' + wd] = { summary: issues.join(' ') || 'ok', nav: r.nav, detail: r };
      }
    }
    window.__respDone = true;
  })();
  return 'started';
};
