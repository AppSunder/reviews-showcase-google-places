<?php

namespace RSGP\Includes;

class Post_Types {

    const FEED_POST_TYPE = 'rsgp_feed';

    public function register() {
        add_action('init', array($this, 'register_post_types'));
        add_filter('map_meta_cap', array($this, 'map_meta_cap'), 10, 4);

        add_action('trash_' . self::FEED_POST_TYPE, array($this, 'trash'), 10, 2);
        add_action('publish_' . self::FEED_POST_TYPE, array($this, 'publish'), 10, 2);
        add_filter('wp_untrash_post_status', array($this, 'untrash_status'), 10, 3);
    }

    // WordPress lets the author of an unpublished post edit it with edit_posts alone; a widget is changed with manage_options whoever made it.
    public function map_meta_cap($caps, $cap, $user_id, $args) {
        if (($cap === 'edit_post' || $cap === 'delete_post') && !empty($args[0]) && get_post_type($args[0]) === self::FEED_POST_TYPE) {
            return array('manage_options');
        }
        return $caps;
    }

    public function untrash_status($new_status, $post_id, $previous_status) {
        return get_post_type($post_id) === self::FEED_POST_TYPE ? $previous_status : $new_status;
    }

    public function register_post_types() {
        $this->register_feed_post_type();
    }

    public function register_feed_post_type() {
        $labels = array(
            'name'                  => _x('Reviews widgets', 'Post Type General Name', 'reviews-showcase-google-places'),
            'singular_name'         => _x('Reviews widget', 'Post Type Singular Name', 'reviews-showcase-google-places'),
            'menu_name'             => __('Reviews widgets', 'reviews-showcase-google-places'),
            'name_admin_bar'        => __('Reviews widget', 'reviews-showcase-google-places'),
            'archives'              => __('Reviews Feed Archives', 'reviews-showcase-google-places'),
            'attributes'            => __('Reviews Feed Attributes', 'reviews-showcase-google-places'),
            'parent_item_colon'     => __('Parent Reviews Feed:', 'reviews-showcase-google-places'),
            'all_items'             => __('Widgets', 'reviews-showcase-google-places'),
            'add_new_item'          => __('Add New Reviews Feed', 'reviews-showcase-google-places'),
            'add_new'               => __('Add Reviews Feed', 'reviews-showcase-google-places'),
            'new_item'              => __('New Reviews Feed', 'reviews-showcase-google-places'),
            'edit_item'             => __('Edit Reviews Feed', 'reviews-showcase-google-places'),
            'update_item'           => __('Update Reviews Feed', 'reviews-showcase-google-places'),
            'view_item'             => __('View Reviews Feed', 'reviews-showcase-google-places'),
            'view_items'            => __('View Reviews Feeds', 'reviews-showcase-google-places'),
            'search_items'          => __('Search Reviews Widgets', 'reviews-showcase-google-places'),
            'not_found'             => __('Not found', 'reviews-showcase-google-places'),
            'not_found_in_trash'    => __('Not found in Trash', 'reviews-showcase-google-places'),
            'featured_image'        => __('Featured Image', 'reviews-showcase-google-places'),
            'set_featured_image'    => __('Set featured image', 'reviews-showcase-google-places'),
            'remove_featured_image' => __('Remove featured image', 'reviews-showcase-google-places'),
            'use_featured_image'    => __('Use as featured image', 'reviews-showcase-google-places'),
            'insert_into_item'      => __('Insert into item', 'reviews-showcase-google-places'),
            'uploaded_to_this_item' => __('Uploaded to this item', 'reviews-showcase-google-places'),
            'items_list'            => __('Reviews Feeds list', 'reviews-showcase-google-places'),
            'items_list_navigation' => __('Reviews Feeds list navigation', 'reviews-showcase-google-places'),
            'filter_items_list'     => __('Filter items list', 'reviews-showcase-google-places'),
        );

        $args = array(
            'label'               => __('Reviews Feed', 'reviews-showcase-google-places'),
            'labels'              => $labels,
            'supports'            => array('title'),
            'taxonomies'          => array(),
            'hierarchical'        => false,
            'public'              => false,
            'show_in_rest'        => false,
            'show_ui'             => true,
            'show_in_menu'        => 'grw',
            'show_in_admin_bar'   => false,
            'show_in_nav_menus'   => false,
            'can_export'          => true,
            'has_archive'         => false,
            'exclude_from_search' => true,
            'publicly_queryable'  => false,
            // Editors (edit_others_posts) open the list to read it; a widget is made, changed, published or trashed with manage_options only.
            'capabilities'        => array(
                'edit_posts'             => 'edit_others_posts',
                'edit_others_posts'      => 'manage_options',
                'edit_published_posts'   => 'manage_options',
                'edit_private_posts'     => 'manage_options',
                'publish_posts'          => 'manage_options',
                'read_private_posts'     => 'manage_options',
                'delete_posts'           => 'manage_options',
                'delete_others_posts'    => 'manage_options',
                'delete_published_posts' => 'manage_options',
                'delete_private_posts'   => 'manage_options',
                'create_posts'           => 'do_not_allow',
            ),
            'map_meta_cap'        => true,
        );

        register_post_type(self::FEED_POST_TYPE, $args);
    }

    // The list is rebuilt from the published widgets themselves, so two saved at once can never drop each other's id:
    // whichever write lands last still holds the whole set.
    private function sync_ids($add = 0, $drop = 0) {
        $ids = get_posts(array(
            'post_type'        => self::FEED_POST_TYPE,
            'post_status'      => 'publish',
            'fields'           => 'ids',
            'posts_per_page'   => -1,
            'no_found_rows'    => true,
            'orderby'          => 'ID',
            'order'            => 'ASC',
            'suppress_filters' => true,
        ));
        if ($add) $ids[] = (int) $add;
        $ids = array_diff(array_unique(array_map('intval', $ids)), array((int) $drop));
        sort($ids);
        update_option('rsgp_feed_ids', implode(',', $ids));
    }

    public function trash($ID) {
        $this->sync_ids(0, $ID);
    }

    public function publish($ID) {
        $this->sync_ids($ID, 0);
    }
}
