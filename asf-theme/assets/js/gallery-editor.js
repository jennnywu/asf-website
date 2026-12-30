/* Gallery page, in the page editor only:
   - "Gallery photos" panel (Page sidebar): pick a category, then add one or more photos
   - "Category" button in the bar above a selected photo
   The categories are the page's filter buttons, so renaming or adding a button updates both lists.
   A photo's category is saved as its "cat-<name>" class, which gallery.js reads on the site. */
(function (wp) {
  'use strict';

  var el = wp.element.createElement;
  var useState = wp.element.useState;
  var useSelect = wp.data.useSelect;
  var SelectControl = wp.components.SelectControl;
  var Button = wp.components.Button;
  var be = wp.blockEditor;
  var DocumentPanel = (wp.editor && wp.editor.PluginDocumentSettingPanel) || (wp.editPost && wp.editPost.PluginDocumentSettingPanel);

  function hasClass(block, name) {
    return !!block && (' ' + (block.attributes.className || '') + ' ').indexOf(' ' + name + ' ') >= 0;
  }

  function findBlocks(blocks, test, found) {
    found = found || [];
    blocks.forEach(function (b) {
      if (test(b)) found.push(b);
      findBlocks(b.innerBlocks, test, found);
    });
    return found;
  }

  function isGrid(b) { return hasClass(b, 'gallery-grid'); }

  // [{label, value}] from the filter buttons, without "All"
  function categories(blocks) {
    return findBlocks(blocks, function (b) { return b.name === 'core/button' && hasClass(b, 'filter-btn'); })
      .map(function (b) {
        var name = String(b.attributes.url || '').split('#')[1] || '';
        return { label: String(b.attributes.text || '').replace(/<[^>]+>/g, '').trim() || name, value: name.toLowerCase() };
      })
      .filter(function (c) { return c.value && c.value !== 'all'; });
  }

  function useCategories() {
    var blocks = useSelect(function (select) { return select('core/block-editor').getBlocks(); }, []);
    return categories(blocks);
  }

  function categoryOf(className) {
    var m = /(?:^|\s)cat-(\S+)/.exec(className || '');
    return m ? m[1] : '';
  }

  function withCategory(className, cat) {
    var keep = (className || '').split(/\s+/).filter(function (c) { return c && c !== 'gallery-item' && c.indexOf('cat-') !== 0; });
    return ['gallery-item'].concat(cat ? ['cat-' + cat] : [], keep).join(' ');
  }

  /* ── Panel: add photos ── */
  function addPhotos(media, cat) {
    var grid = findBlocks(wp.data.select('core/block-editor').getBlocks(), isGrid)[0];
    var photos = [].concat(media).filter(function (m) { return m && m.url; }).map(function (m) {
      var size = m.sizes && m.sizes.large ? 'large' : 'full';
      return wp.blocks.createBlock('core/image', {
        id: m.id,
        url: size === 'large' ? m.sizes.large.url : m.url,
        alt: m.alt || '',
        sizeSlug: size,
        className: withCategory('', cat),
        metadata: { name: 'Photo' }
      });
    });
    if (!grid || !photos.length) return;
    // Newest first
    wp.data.dispatch('core/block-editor').insertBlocks(photos, 0, grid.clientId, false);
    wp.data.dispatch('core/notices').createSuccessNotice(
      (photos.length === 1 ? '1 photo' : photos.length + ' photos') + ' added at the top of the gallery. Click Save to keep the change.',
      { type: 'snackbar' }
    );
  }

  function AddPhotosPanel() {
    var cats = useCategories();
    var state = useState('');
    var cat = state[0];
    // Start open, so it's easy to find
    wp.element.useEffect(function () {
      var panel = 'asf-gallery/asf-gallery';
      if (!wp.data.select('core/editor').isEditorPanelOpened(panel)) wp.data.dispatch('core/editor').toggleEditorPanelOpened(panel);
    }, []);
    return el(DocumentPanel, { name: 'asf-gallery', title: 'Gallery photos', className: 'asf-gallery-panel' },
      el(SelectControl, {
        label: '1. Choose a category',
        value: cat,
        options: [{ label: 'Select…', value: '', disabled: true }].concat(cats),
        onChange: state[1],
        __nextHasNoMarginBottom: true,
        __next40pxDefaultSize: true
      }),
      el('p', { style: { margin: '16px 0 8px' } }, '2. Upload or pick one or more photos'),
      el(be.MediaUploadCheck, {},
        el(be.MediaUpload, {
          title: 'Add gallery photos',
          allowedTypes: ['image'],
          multiple: 'add', // clicking several photos selects them all, no Ctrl key needed
          onSelect: function (media) { addPhotos(media, cat); },
          render: function (o) {
            return el(Button, { variant: 'primary', onClick: o.open, disabled: !cat, __next40pxDefaultSize: true }, 'Add photos');
          }
        })
      ),
      el('p', { style: { margin: '16px 0 0', color: '#757575' } }, 'To change a photo’s category later, click the photo, then the “Category” button above it.')
    );
  }
  if (DocumentPanel) wp.plugins.registerPlugin('asf-gallery', { render: AddPhotosPanel, icon: null });

  /* ── Category button on each photo ── */
  function CategoryControl(props) {
    var cats = useCategories();
    var inGrid = useSelect(function (select) {
      var s = select('core/block-editor');
      return s.getBlockParents(props.clientId).some(function (id) { return isGrid(s.getBlock(id)); });
    }, [props.clientId]);
    if (!inGrid) return null;
    var cat = categoryOf(props.attributes.className);
    var current = cats.filter(function (c) { return c.value === cat; })[0];
    return el(be.BlockControls, { group: 'other' },
      el(wp.components.ToolbarDropdownMenu, {
        icon: null,
        text: 'Category: ' + (current ? current.label : cat || 'None'),
        label: 'Gallery category',
        controls: cats.concat([{ label: 'None (shows under All only)', value: '' }]).map(function (c) {
          return {
            title: c.label,
            role: 'menuitemradio',
            isActive: c.value === cat,
            onClick: function () { props.setAttributes({ className: withCategory(props.attributes.className, c.value) }); }
          };
        })
      })
    );
  }

  wp.hooks.addFilter('editor.BlockEdit', 'asf/gallery-category', wp.compose.createHigherOrderComponent(function (BlockEdit) {
    return function (props) {
      return el(wp.element.Fragment, {},
        props.name === 'core/image' && props.isSelected ? el(CategoryControl, props) : null,
        el(BlockEdit, props)
      );
    };
  }, 'withGalleryCategory'));
})(window.wp);
