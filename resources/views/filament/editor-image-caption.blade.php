{{-- Text editor (posts, pages...): the media library's picture is inserted without its caption. This puts the picture's caption after it, in the same paragraph,
     which is how the editor keeps a picture and its caption (the website turns it into a figure with a caption). Nothing is added when the picture has no caption. --}}
<script>
(function () {
    if (window.__athEditorCaption) return;
    window.__athEditorCaption = true;
    var editorEl = null;

    // remember which editor the media button belongs to (the library's own script does the same for the picture)
    document.addEventListener('click', function (e) {
        var btn = e.target.closest && e.target.closest('button');
        var wrap = btn && btn.closest('.fi-fo-rich-editor');
        editorEl = wrap ? wrap.querySelector('[x-data*="richEditorFormComponent"]') : editorEl;
    }, true);

    window.addEventListener('insert-media', function (e) {
        var d = Array.isArray(e.detail) ? e.detail[0] : e.detail;
        if (!d || d.context !== 'richEditor') return;
        var item = (Array.isArray(d.media) ? d.media : [d.media])[0];
        var text = item && item.caption ? String(item.caption).trim() : '';
        var el = editorEl;
        if (!text || !el) return;
        // the library's script inserts the picture first (it waits a moment to restore the cursor); the caption follows it
        setTimeout(function () {
            try {
                var ed = window.Alpine.$data(el).getEditor();
                if (ed) ed.chain().focus().insertContent({ type: 'text', text: text }).run();
            } catch (err) { /* the picture stays without its caption */ }
        }, 350);
    });
})();
</script>
