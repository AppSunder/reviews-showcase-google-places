(function(blocks, blockEditor, element, components, i18n) {

    var el            = element.createElement,
        SelectControl = components.SelectControl,
        Button        = components.Button,
        __            = i18n.__;

    // The widgets as the page loaded them, re-read when a select is focused or the tab comes back: a widget made in another tab is offered.
    var feeds = rsgpBlockData.feeds, listeners = [], loading = null;
    function reload() {
        if (loading || !listeners.length) return;
        var fd = new FormData();
        fd.append('action', 'grw_feeds');
        fd.append('grw_nonce', rsgpBlockData.nonce);
        loading = fetch(rsgpBlockData.ajax, {method: 'POST', credentials: 'same-origin', body: fd})
            .then(function(r) { return r.json(); })
            .then(function(res) {
                if (res && res.status === 'success') {
                    feeds = res.result;
                    listeners.forEach(function(f) { f(feeds); });
                }
            })
            .catch(function() {})
            .then(function() { loading = null; });
    }
    document.addEventListener('visibilitychange', function() { if (document.visibilityState === 'visible') reload(); });

    var settings = {
        apiVersion: 3,
        title: __('Google Reviews Block', 'appsunder-reviews-for-google-places'),
        icon: 'star-filled',
        category: 'widgets',
        keywords: ['google', 'reviews', 'google reviews', 'block'],
        attributes: {id: {type: 'string'}},

        edit: function(props) {

            var attributes = props.attributes;
            var blockProps = blockEditor.useBlockProps();
            var state = element.useState(feeds), list = state[0], setList = state[1];
            element.useEffect(function() {
                listeners.push(setList);
                return function() { var i = listeners.indexOf(setList); if (i >= 0) listeners.splice(i, 1); };
            }, []);

            var options = [{label: __('Select reviews widget', 'appsunder-reviews-for-google-places'), value: ''}];
            for (var i = 0; i < list.length; i++) {
                options.push({label: list[i].name, value: String(list[i].id)});
            }
            var chosen = list.some(function(feed) { return String(feed.id) === attributes.id; });

            return el(
                'div',
                blockProps,
                el(
                    SelectControl,
                    {
                        label: __('Reviews widget', 'appsunder-reviews-for-google-places'),
                        name: 'id',
                        value: attributes.id || '',
                        options: options,
                        onChange: function(newval) {
                            props.setAttributes({id: newval});
                        },
                        onFocus: reload
                    }
                ),
                rsgpBlockData.manage && el(
                    Button,
                    {
                        text: __('Edit reviews widget', 'appsunder-reviews-for-google-places'),
                        href: rsgpBlockData.createUrl + '&grw_feed_id=' + attributes.id,
                        disabled: !chosen,
                        target: '_blank'
                    }
                ),
                rsgpBlockData.manage && el(
                    Button,
                    {
                        text: __('Create new reviews widget', 'appsunder-reviews-for-google-places'),
                        href: rsgpBlockData.createUrl,
                        target: '_blank'
                    }
                )
            );
        },

        save: function() {
            return null;
        }
    };

    blocks.registerBlockType('appsunder-reviews-for-google-places/reviews', settings);
    // Pages keep the block name they were saved with: this plugin's until 1.3.2, or the original plugin's. Both keep showing and
    // editing, and are left out of the inserter.
    var old = Object.assign({}, settings, {supports: {inserter: false}});
    blocks.registerBlockType('reviews-showcase-google-places/reviews', old);
    if (rsgpBlockData.legacy) {
        blocks.registerBlockType('widget-google-reviews/reviews', old);
    }
}(
    window.wp.blocks,
    window.wp.blockEditor,
    window.wp.element,
    window.wp.components,
    window.wp.i18n
));
