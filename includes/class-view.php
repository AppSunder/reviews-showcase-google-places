<?php

namespace RSGP\Includes;

use RSGP\Includes\Core\Badge_Live;
use RSGP\Includes\Core\Core;

class View {

    const G_AVA_SIZE = 's120';

    public static $rendered = array();

    public function render($feed_id, $businesses, $reviews, $options, $is_admin = false) {
        ob_start();

        $max_width = $options->max_width;
        if (is_numeric($max_width)) {
            $max_width = $max_width . 'px';
        }
        $max_height = $options->max_height;
        if (is_numeric($max_height)) {
            $max_height = $max_height . 'px';
        }

        $style = '';
        if (!empty($max_width)) {
            $style .= 'width:' . $max_width . '!important;';
        }
        if (!empty($max_height)) {
            $style .= 'height:' . $max_height . '!important;overflow-y:auto!important;';
        }
        if ($options->centered) {
            $style .= 'margin:0 auto!important;';
        }
        $card = in_array($options->view_mode, array('slider', 'grid'), true) ? $this->card($options, $is_admin) : null;
        if ($card) {
            $style .= $card['style'];
        }
        if (!empty($options->style_vars) && is_string($options->style_vars)) {
            $style .= $options->style_vars;
        }
        $style .= Themes::css_vars(isset($options->css_vars) ? $options->css_vars : '');

        $cls = $this->root_cls($options);
        self::$rendered[] = (string) $feed_id;

        ?><div class="wp-gr rpi<?php echo esc_attr($cls); ?>"<?php if ($style) { ?> style="<?php echo esc_attr($style); ?>"<?php } ?> data-id="<?php echo esc_attr($feed_id); ?>" data-layout="<?php echo esc_attr($options->view_mode); ?>" data-exec="false" data-options='<?php echo esc_attr($this->options($options)); ?>'<?php if ($this->badge_popup($reviews, $options)) { ?> data-reviews="<?php echo esc_url(admin_url('admin-ajax.php?action=grw_reviews&id=' . (int) $feed_id) . (!isset($options->popup_kw) || $options->popup_kw === '' ? '' : '&kw=' . rawurlencode($options->popup_kw) . '&min=' . (int) $options->popup_min)); ?>"<?php } ?>><?php
            $rows = false;
            switch ($options->view_mode) {
                case 'slider':
                    $this->render_slider($businesses, $reviews, $options, $is_admin, $card);
                    $rows = true;
                    break;
                case 'grid':
                    $this->render_grid($businesses, $reviews, $options, $is_admin, $card);
                    $rows = true;
                    break;
                case 'list':
                    $this->render_list($businesses, $reviews, $options, $is_admin);
                    break;
                case 'rating':
                    $this->render_rating($businesses, $reviews, $options, $is_admin);
                    break;
                case 'badge':
                    $this->render_badge($businesses, $reviews, $options, $is_admin);
                    break;
                default:
                    $this->render_list($businesses, $reviews, $options, $is_admin);
            }

            if ($rows) {
                ?><script>(function(p){if(!p)return;let w=p.offsetWidth,m=function(a,b){return Math.min(a,b)===a};p.querySelector('.grw-row').classList.replace('grw-row-m','grw-row-'+(m(w,510)?'xs':m(w,750)?'x':m(w,1100)?'s':m(w,1450)?'m':m(w,1800)?'l':'xl'))})(document.currentScript?.closest('.wp-gr'))</script><?php
            }
        ?></div><?php
        return preg_replace('/[\n\r]|(>)\s+(<)/', '$1$2', ob_get_clean());
    }

    private function root_cls($options) {
        return $options->dark_theme ? ' wp-dark' : '';
    }

    private function options($options) {
        return wp_json_encode(
            array(
                'text_size' => $options->text_size,
                'trans'     => array(
                    'read more' => __('read more', 'reviews-showcase-google-places')
                )
            )
        );
    }

    private function render_slider($businesses, $reviews, $options, $is_admin = false, $card = null) {
        $pos = count($businesses) < 1 ? '' : (in_array($options->slider_head_pos, array('1', '3')) ? $options->slider_head_pos : '2');
        $biz = self::header_place($businesses);
        $header = function() use ($biz, $reviews, $options, $pos) {
            if ($biz) $this->grw_place($biz->rating, $biz, $biz->photo, $reviews, $options, true, $pos != '2');
        };
        if ($pos == '1') $header();
        ?><div class="grw-row grw-row-m" data-options='<?php
            echo esc_attr(wp_json_encode(
                array(
                    'speed'       => $options->slider_speed ? $options->slider_speed : 3,
                    'autoplay'    => $options->slider_autoplay,
                    'mousestop'   => $options->slider_mousestop,
                    'breakpoints' => $options->slider_breakpoints
                )
            )); ?>'><?php
            if ($pos == '2') $header();
            $count = count($reviews);
            if ($count > 0) {
            ?><div class="rpi-slides-root grw-content">
                <div class="grw-content-inner"><?php
                $cls = 'rpi-slides grw-reviews';
                if (!$options->slider_hide_prevnext) {
                    $cls .= ' rpi-slides-bite';
                    ?><button class="rpi-ltgt rpi-lt grw-prev" aria-label="<?php esc_attr_e('Previous', 'reviews-showcase-google-places'); ?>" tabindex="0"></button><?php
                }
                    ?><div class="<?php echo esc_attr($cls); ?>" data-count="<?php echo (int) $count; ?>" data-offset="<?php echo (int) $count; ?>"><?php
                        foreach ($reviews as $review) {
                            $this->grw_slider_review($review, false, $options, $is_admin, $card);
                        }
                    ?></div><?php
                if (!$options->slider_hide_prevnext) {
                    ?><button class="rpi-ltgt rpi-gt grw-next" aria-label="<?php esc_attr_e('Next', 'reviews-showcase-google-places'); ?>" tabindex="0"></button><?php
                }
                if (!$options->slider_hide_dots) {
                    ?><div class="rpi-dots-wrap"><div class="rpi-dots"></div></div><?php
                }
                ?></div>
            </div><?php
            }
        ?></div><?php
        if ($pos == '3') $header();
    }

    private function render_grid($businesses, $reviews, $options, $is_admin = false, $card = null) {
        $pagination = max(0, (int) $options->pagination);
        $hr = false;
        // Below only on a card preset grid: an older grid may still carry "below" from its slider days, when grids ignored it.
        $below = $card && $options->slider_head_pos == '3';
        $biz = self::header_place($businesses);
        $header = function() use ($biz, $reviews, $options) {
            if ($biz) $this->grw_place($biz->rating, $biz, $biz->photo, $reviews, $options, true, true);
        };
        if (!$below) $header();
        ?><div class="grw-row grw-row-m" data-options='<?php
            echo esc_attr(wp_json_encode(
                array(
                    'breakpoints' => $options->slider_breakpoints
                )
            )); ?>'>
            <?php if (count($reviews) > 0) { ?>
            <div class="grw-content">
                <div class="grw-content-inner">
                    <div class="grw-reviews">
                        <?php
                        if (count($reviews) > 0) {
                            $i = 0;
                            foreach ($reviews as $review) {
                                if ($pagination > 0 && $pagination <= $i++) {
                                    $hr = true;
                                }
                                $this->grw_slider_review($review, $hr, $options, $is_admin, $card);
                            }
                        }
                        ?>
                    </div>
                </div>
                <?php if ($pagination > 0 && $hr) { ?>
                <a class="wp-google-url" href="#" onclick="return rsgp_next_reviews.call(this, 'grw', <?php echo (int) $pagination; ?>);">
                    <?php echo esc_html__('More reviews', 'reviews-showcase-google-places'); ?>
                </a>
                <?php } ?>
            </div>
            <?php } ?>
        </div><?php
        if ($below) $header();
    }

    private function render_list($businesses, $reviews, $options, $is_admin = false) {
        $biz = self::header_place($businesses);
        ?><div class="wp-google-list"><?php
            if ($biz) $this->grw_place($biz->rating, $biz, $biz->photo, $reviews, $options);
            if (!$options->hide_reviews) {
                $this->grw_place_reviews($reviews, $options, $is_admin, $biz);
            }
        ?></div><?php
    }

    private function render_rating($businesses, $reviews, $options, $is_admin = false) {
        $popup = $options->rating_popup && !$options->hide_reviews && count($reviews) > 0;
        $biz = self::header_place($businesses);
        ?><div class="wp-google-list<?php if ($popup) { echo ' grw-rating'; } ?>"><?php
            if ($biz) $this->grw_place($biz->rating, $biz, $biz->photo, $reviews, $options);
            if ($popup) {
                $this->render_popup($reviews, $options, $is_admin);
            }
        ?></div><?php
    }

    // The markup mirrors rpi.Badge.Live.render() in badge.js: PHP prints the first frame, the script only rotates the second line.
    private function render_badge($businesses, $reviews, $options, $is_admin = false) {
        $biz = Badge_Live::summary($businesses);
        if (!$biz) return;

        $live = Badge_Live::build($reviews);
        $pos = $this->badge_pos($options);
        $bar = !empty($options->badge_bar);
        $edge = (!$bar || $pos === 'embed') ? $pos : (strpos($pos, 'top') === 0 ? 'top' : 'bottom');
        $compact = $options->badge_compact || $bar;
        $tone = in_array($options->badge_tone, array('light', 'dark', 'glass', 'glass-dark'), true) ? $options->badge_tone : 'light';

        $cls = array('rpi-badge', 'rpi-badge-' . $tone);
        if ($compact)                          $cls[] = 'rpi-badge-compact';
        if ($options->badge_onestar)           $cls[] = 'rpi-badge-onestar';
        if ($options->badge_order === 'stars') $cls[] = 'rpi-badge-starsfirst';
        if ($options->badge_width === 'auto')  $cls[] = 'rpi-badge-fit';
        if ($bar)                              $cls[] = 'rpi-badge-bar';

        $style = array();
        if ($options->badge_size) $style[] = '--badge-fs:' . (float) $options->badge_size . 'px';
        if ($options->badge_width && $options->badge_width !== 'auto') $style[] = '--badge-width:' . (int) $options->badge_width . 'px';
        $style[] = 'display:none';

        $count = number_format_i18n((int) $biz->review_count);
        $stars = '<span class="rpi-stars" style="--rating:' . esc_attr($biz->rating) . '">' . esc_html($biz->rating) . '</span>';
        $provider = $biz->provider === 'summary' ? 'google' : $biz->provider;
        $top_rated = $options->badge_toprated
            && (float) $biz->rating >= Badge_Live::TOP_RATED_MIN_RATING
            && (int) $biz->review_count >= Badge_Live::TOP_RATED_MIN_TOTAL;
        $popup = $this->badge_popup($reviews, $options);
        $model = $this->rating_model($options);

        ?><div class="rpi-badge-cnt rpi-badge-live rpi-badge-<?php echo esc_attr($edge); if ($bar) echo ' rpi-badge-cnt-bar'; if ($options->hide_float_badge) echo ' rpi-badge-hide'; ?>" data-opts='<?php echo esc_attr($this->badge_options($options, $live, $biz, $businesses, $model)); ?>'>
            <div class="<?php echo esc_attr(implode(' ', $cls)); ?>" style="<?php echo esc_attr(implode(';', $style)); ?>"<?php if ($biz->provider !== 'summary') { ?> data-id="<?php echo esc_attr($biz->id); ?>" data-provider="<?php echo esc_attr($biz->provider); ?>"<?php } ?>>
                <?php if ($options->badge_close) { ?><div class="rpi-x"></div><?php } ?>
                <?php if ($model) {
                    $p = $this->rating_product($biz, $biz->rating, $biz->photo, $reviews, $options, $live);
                    $p['slot'] = 'rpi-badge-body' . ($popup ? ' rpi-badge-clickable' : '');
                    $p['frame'] = '';
                    echo Card_Engine::render((object) array('provider' => $provider), $model, $p); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Card_Engine builds its markup from escaped values
                } else { ?>
                <div class="rpi-badge-body<?php if ($popup) echo ' rpi-badge-clickable'; ?>">
                    <?php if (!$compact && !$options->badge_logo_hide) echo $this->logo($provider); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- markup built and escaped by a View helper ?>
                    <div class="rpi-badge-main">
                        <div class="rpi-badge-head">
                            <?php echo ($compact && !$options->badge_logo_hide) ? $this->logo($provider, $stars) : $stars; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- markup built and escaped by a View helper ?>
                            <?php if (!$options->badge_based_hide) { ?><span class="rpi-badge-count"><?php echo esc_html($options->badge_dot ? '· ' . $count : '(' . $count . ')'); ?></span><?php } ?>
                            <?php if ($top_rated) { ?><span class="rpi-badge-label<?php if ($options->badge_icon) echo ' rpi-badge-ico-' . esc_attr($options->badge_icon); ?>">· <i><?php echo esc_html__('Top rated', 'reviews-showcase-google-places'); ?></i></span><?php } ?>
                        </div>
                        <div class="rpi-badge-feed"><span><?php echo $this->badge_first($biz, $live, $options->badge_author_hide); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- markup built and escaped by a View helper ?></span></div>
                    </div>
                </div>
                <?php } ?>
            </div>
        </div><?php
    }

    // The attrs of an element in a parsed layout, or an empty array.
    private static function element_attrs($model, $el) {
        $walk = function($n) use (&$walk, $el) {
            if (isset($n['el'])) return $n['el'] === $el ? (isset($n['attrs']) ? $n['attrs'] : array()) : null;
            foreach (isset($n['items']) ? $n['items'] : array() as $c) {
                $found = $walk($c);
                if ($found !== null) return $found;
            }
            return null;
        };
        foreach ($model['sections'] as $c) {
            $found = $walk($c);
            if ($found !== null) return $found;
        }
        return array();
    }

    // The rating layout as a model, or null when the widget has none or it does not parse: the header and badge flags draw it then.
    private function rating_model($options) {
        if (empty($options->rating_layout) || !is_string($options->rating_layout)) return null;
        try {
            return Card_Engine::parse($options->rating_layout, 'rating');
        } catch (\InvalidArgumentException $e) {
            return null;
        }
    }

    /*
     * The elements of a rating block, each drawn by grw's own helpers; the engine arranges them for a header or a live badge.
     * $live (phrases, recent) is built from the reviews only when an element needs it.
     */
    private function rating_product($place, $rating, $photo, $reviews, $options, $live = null) {
        $cls = function($o, $base = '') { return trim($base . ' ' . $o['cls']); };
        $attr = function($o, $name) { return isset($o['attrs'][$name]) ? $o['attrs'][$name] : null; };
        $provider = $place->provider === 'summary' ? 'google' : $place->provider;
        $pid = self::place_id($place);
        $count = number_format_i18n((int) $place->review_count);
        $top = !empty($options->preview_toprated)
            || (float) $rating >= Badge_Live::TOP_RATED_MIN_RATING && (int) $place->review_count >= Badge_Live::TOP_RATED_MIN_TOTAL;
        $phrases = function() use (&$live, $reviews) {
            if ($live === null) $live = Badge_Live::build($reviews);
            return $live;
        };
        $logo = function($o) use ($provider) {
            return $o['logo'] ? ' rpi-logo_after rpi-logo-' . esc_attr($provider) : '';
        };
        return array(
            'photo' => function($d, $o) use ($place, $photo, $options, $cls, $logo) {
                /* translators: %s: the business name */
                $alt = empty($options->aria_label) ? sprintf(__('%s place picture', 'reviews-showcase-google-places'), $place->name) : '';
                return $this->capture('grw_image', $photo, $alt, $options->lazy_load_img, 'data:image/gif;base64,R0lGODlhAQABAIAAAAAAAP///yH5BAEAAAAALAAAAAABAAEAAAIBRAA7', '', $cls($o) . $logo($o));
            },
            'name' => function($d, $o) use ($place, $options, $cls, $logo) {
                $inner = $options->disable_biz_link || empty($place->url)
                    ? '<span>' . esc_html($place->name) . '</span>'
                    /* translators: %s: the business name */
                    : $this->capture('grw_anchor', $place->url, '', $place->name, $options, sprintf(__('%s place profile', 'reviews-showcase-google-places'), $place->name));
                return '<div class="' . $cls($o, 'wp-google-name') . $logo($o) . '">' . $inner . '</div>';
            },
            'title' => function($d, $o) use ($cls) {
                return '<div class="' . $cls($o, 'wp-google-title') . '">' . esc_html__('Google Rating', 'reviews-showcase-google-places') . '</div>';
            },
            'scale' => function($d, $o) use ($rating, $place, $cls) {
                return '<div class="' . $cls($o, 'wp-google-scale') . '">' . esc_html($this->scale($rating, $place->review_count)) . '</div>';
            },
            'grade' => function($d, $o) use ($rating, $cls, $attr) {
                return '<span class="' . $cls($o, 'grw-grade') . '">' . esc_html($rating) . ($attr($o, 'outof') ? '<small>/5</small>' : '') . '</span>';
            },
            // A logo drawn by ::before would clash with the stars' own pseudo-elements, so the stars get a wrapper that carries it.
            'stars' => function($d, $o) use ($rating, $options, $provider, $attr) {
                $stars = '<span class="' . trim('rpi-stars ' . ($attr($o, 'first') ? 'rpi-stars-first ' : '') . ($o['logo'] ? '' : $o['cls'])) . '"' . $this->grw_rating_label($options, $rating) .
                    ' style="--rating:' . esc_attr($rating) . ($attr($o, 'one') ? ';--stars:1' : '') . '">' . ($attr($o, 'nonum') ? '' : esc_html($rating)) . '</span>';
                return $o['logo'] ? '<span class="' . trim('rpi-logo rpi-logo-' . esc_attr($provider) . ' ' . $o['cls']) . '">' . $stars . '</span>' : $stars;
            },
            'based' => function($d, $o) use ($place, $options, $count, $cls, $attr) {
                // The badge's '%1 reviews' is already translated into every plugin language.
                /* translators: %1: the number of reviews. %s in the second string is the same number */
                $text = $attr($o, 'short') ? str_replace('%1', '%s', __('%1 reviews', 'reviews-showcase-google-places')) : __('Based on %s reviews', 'reviews-showcase-google-places');
                return '<div class="' . $cls($o, 'wp-google-based') . '">' . ($attr($o, 'dot') ? '· ' : '') . $this->based($text, $count, $attr($o, 'bold')) . '</div>';
            },
            'count' => function($d, $o) use ($count, $cls, $attr) {
                $n = $attr($o, 'bold') ? '<b>' . $count . '</b>' : $count;
                return '<span class="' . $cls($o, 'rpi-badge-count') . '">' . ($attr($o, 'dot') ? '· ' . $n : '(' . $n . ')') . '</span>';
            },
            'powered' => function($d, $o) use ($cls, $attr) {
                return $this->capture('grw_powered', (bool) $attr($o, 'short'), $o['cls']);
            },
            'logo' => function($d, $o) use ($provider) {
                return $this->logo($provider, '', $o['cls']);
            },
            'label' => function($d, $o) use ($top, $cls, $attr) {
                if (!$top) return '';
                $icon = $attr($o, 'icon');
                return '<span class="' . $cls($o, 'rpi-badge-label' . (is_string($icon) && $icon !== '' ? ' rpi-badge-ico-' . esc_attr($icon) : '')) . '">' . ($attr($o, 'dot') ? '· ' : '') . '<i>' . esc_html__('Top rated', 'reviews-showcase-google-places') . '</i></span>';
            },
            'phrase' => function($d, $o) use ($place, $phrases, $cls, $attr) {
                return '<div class="' . $cls($o, 'rpi-badge-feed') . '"><span>' . $this->badge_first($place, $phrases(), (bool) $attr($o, 'noauthor')) . '</span></div>';
            },
            'avatars' => function($d, $o) use ($reviews, $options, $cls, $attr) {
                $n = is_int($attr($o, 'n')) ? max(1, min(10, $attr($o, 'n'))) : 5;
                $html = '';
                foreach (array_slice($reviews, 0, $n) as $review) $html .= $this->capture('review_photo', $review, $options);
                return '<span class="' . $cls($o, 'grw-avatars') . '">' . $html . '</span>';
            },
            'write' => function($d, $o) use ($pid, $options, $cls) {
                return '<div class="' . $cls($o, 'wp-google-wr') . '">' . $this->capture('grw_anchor', 'https://search.google.com/local/writereview?placeid=' . $pid, '', __('review us on', 'reviews-showcase-google-places'),
                    $options, __('review us on Google', 'reviews-showcase-google-places'), 'return rsgp_leave_review_window.call(this)', $this->logo('google')) . '</div>';
            },
            'seeall' => function($d, $o) use ($place, $pid, $options, $cls) {
                $url = $options->google_def_rev_link && !empty($place->url) ? $place->url : 'https://search.google.com/local/reviews?placeid=' . $pid;
                return $this->capture('grw_anchor', $url, $cls($o, 'wp-google-url'), __('See All Reviews', 'reviews-showcase-google-places'), $options, __('All reviews', 'reviews-showcase-google-places'));
            },
        );
    }

    // The header of a rating layout; false when the widget has none, so the header flags draw it.
    private function rating($rating, $place, $photo, $reviews, $options, $wide) {
        $model = $this->rating_model($options);
        if (!$model) return false;
        $p = $this->rating_product($place, $rating, $photo, $reviews, $options);
        $p['slot'] = 'grw-header' . ($wide ? ' rpi-flx rpi-row12-center' : '');
        $p['slot_attrs'] = function() use ($wide, $options) {
            return $wide && $options->slider_hide_prevnext ? ' style="--slider-offset:0px"' : '';
        };
        $p['frame'] = 'grw-header-inner';
        echo Card_Engine::render((object) array('provider' => 'google'), $model, $p); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Card_Engine builds its markup from escaped values
        return true;
    }

    public function badge_popup($reviews, $options) {
        return $options->view_mode === 'badge' && $options->badge_click !== 'disable' && !$options->hide_reviews && count($reviews) > 0;
    }

    public function render_popup($reviews, $options, $is_admin = false) {
        // The popup scrolls, so paging inside it would only hide reviews behind a click.
        $popup_options = clone $options;
        $popup_options->pagination = 0;
        ?><div class="wp-gr rpi<?php echo esc_attr($this->root_cls($options)); ?> grw-popup"><?php
            $this->grw_place_reviews($reviews, $popup_options, $is_admin);
        ?></div><?php
    }

    private function badge_pos($options) {
        $valid = array('left', 'right', 'top-left', 'top-right', 'top', 'bottom', 'embed');
        return in_array($options->badge_pos, $valid, true) ? $options->badge_pos : 'right';
    }

    private function badge_options($options, $live, $biz, $businesses, $model = null) {
        $opts = array();
        foreach (Core::badge_option_keys() as $key) {
            if (isset($options->$key) && $options->$key !== '' && $options->$key !== false) {
                $opts[$key] = $options->$key;
            }
        }
        // badge.js rotates the phrases itself and takes the author decision from the options: the layout owns it, so it is handed over here.
        if ($model) $opts['badge_author_hide'] = !empty(self::element_attrs($model, 'phrase')['noauthor']);
        $opts['badge_style'] = 'live';
        $opts['badge_pos'] = $this->badge_pos($options);
        $opts['live'] = $live;
        // badge.js reads the business behind the facts from data.bizs, the same shape the preview sends.
        $bizs = array();
        foreach ($businesses as $b) {
            $bizs[] = array('id' => $b->id, 'provider' => $b->provider, 'rating' => $b->rating, 'total' => (int) $b->review_count);
        }
        if ($biz->provider === 'summary') {
            array_unshift($bizs, array('id' => 'summary', 'provider' => 'summary', 'rating' => $biz->rating, 'total' => (int) $biz->review_count));
        }
        $opts['data'] = array('bizs' => $bizs);
        $opts['lang'] = substr(get_locale(), 0, 2);
        $opts['trans'] = array(
            'Top rated'                            => __('Top rated', 'reviews-showcase-google-places'),
            /* translators: %s: how long ago the latest review was written */
            'Latest review %s'                     => __('Latest review %s', 'reviews-showcase-google-places'),
            '%1 of the last %2 reviews are 5 stars' => __('%1 of the last %2 reviews are 5 stars', 'reviews-showcase-google-places'),
            '%1 reviews on %2'                     => __('%1 reviews on %2', 'reviews-showcase-google-places'),
            /* translators: %1: the number of reviews. %s in the second string is the same number */
            '%1 reviews'                           => __('%1 reviews', 'reviews-showcase-google-places'),
            '%1 left %2 review'                    => __('%1 left %2 review', 'reviews-showcase-google-places'),
        );
        return wp_json_encode($opts, JSON_UNESCAPED_UNICODE);
    }

    private function badge_first($biz, $live, $hide_author) {
        if (!empty($live['phrases'])) {
            $p = $live['phrases'][0];
            $author = $hide_author ? '' : Badge_Live::short_name($p['a']);
            return '<q>' . esc_html($p['t']) . '…</q>' . ($author ? ' <b>' . esc_html($author) . '</b>' : '');
        }
        $provider = $biz->provider === 'summary' ? '' : ucfirst($biz->provider);
        $count = '<b>' . number_format_i18n((int) $biz->review_count) . '</b>';
        return $provider
            ? str_replace(array('%1', '%2'), array($count, esc_html($provider)), esc_html__('%1 reviews on %2', 'reviews-showcase-google-places'))
            /* translators: %1: the number of reviews. %s in the second string is the same number */
            : str_replace('%1', $count, esc_html__('%1 reviews', 'reviews-showcase-google-places'));
    }

    // The one place a header shows, as the badge draws it: the summary of several places (the rating weighted by the counts, the
    // total count, the first place's name, photo and link), the place itself when there is one, null when there is none.
    private static function header_place($businesses) {
        return Badge_Live::summary($businesses);
    }

    // The Google place id behind a header's links: a summary links to its first place.
    private static function place_id($place) {
        return $place->provider === 'summary' && !empty($place->wr) ? substr($place->wr, strlen('google:')) : $place->id;
    }

    function grw_place($rating, $place, $place_img, $reviews, $options, $show_powered = true, $wide = false) {
        if ($this->rating($rating, $place, $place_img, $reviews, $options, $wide)) return;
        $style = $options->header_center ? 'style="--dir:column;--align:center;--star-align-self:center"' : '';
        $wr = function() use ($place, $options) {
            if ($options->hide_writereview) return;
            ?><div class="wp-google-wr"><?php
                // phpcs:disable WordPress.Security.EscapeOutput.OutputNotEscaped -- grw_anchor() escapes the link and the logo is built by logo()
                echo $this->grw_anchor(
                    'https://search.google.com/local/writereview?placeid=' . self::place_id($place),
                    '',
                    __('review us on', 'reviews-showcase-google-places'),
                    $options,
                    __('review us on Google', 'reviews-showcase-google-places'),
                    'return rsgp_leave_review_window.call(this)',
                    $this->logo('google')
                );
                // phpcs:enable WordPress.Security.EscapeOutput.OutputNotEscaped
            ?></div><?php
        };
        ?><div class="grw-header<?php if ($wide) echo ' rpi-flx rpi-row12-center'; ?>"<?php if ($wide && $options->slider_hide_prevnext) echo ' style="--slider-offset:0px"'; ?>>
            <div class="grw-header-inner rpi-flx rpi-row12<?php if ($wide && $options->header_center) echo ' grw-center'; ?>"<?php echo $style; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- a style attribute built from fixed strings ?>><?php
                if (!$options->header_hide_photo) {
                    /* translators: %s: the business name */
                    $alt_val = sprintf(__('%s place picture', 'reviews-showcase-google-places'), $place->name);
                    $alt = empty($options->aria_label) ? $alt_val : ($options->header_hide_name ? $alt_val : '');
                    $this->grw_image($place_img, $alt, $options->lazy_load_img);
                }
                ?><div class="rpi-flx rpi-col8"<?php echo $style; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- a style attribute built from fixed strings ?>><?php
                    $item = function($key) use ($rating, $place, $options, $show_powered) {
                        switch ($key) {
                            case 'platform':
                                if ($show_powered && $options->header_platform) $this->grw_powered(true);
                                break;
                            case 'scale':
                                if ($options->header_show_scale) {
                                    ?><div class="wp-google-scale"><?php echo esc_html($this->scale($rating, $place->review_count)); ?></div><?php
                                }
                                break;
                            case 'name':
                                if ($options->header_hide_name) break;
                                ?><div class="wp-google-name"><?php
                                if ($options->disable_biz_link || empty($place->url)) {
                                    ?><span><?php echo esc_html($place->name); ?></span><?php
                                } else {
                                    /* translators: %s: the business name */
                                    echo $this->grw_anchor($place->url, '', $place->name, $options, sprintf(__('%s place profile', 'reviews-showcase-google-places'), $place->name)); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- markup built and escaped by a View helper
                                }
                                ?></div><?php
                                break;
                            case 'stars':
                                ?><span class="rpi-stars"<?php echo $this->grw_rating_label($options, $rating); ?> style="--rating:<?php echo esc_attr($rating); ?>"><?php if (!$options->header_hide_grade) echo esc_html($rating); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- markup built and escaped by a View helper ?></span><?php
                                break;
                            case 'based':
                                if (!$options->hide_based_on && isset($place->review_count)) {
                                    // The badge's '%1 reviews' is already translated into every plugin language.
                                    /* translators: %1: the number of reviews. %s in the second string is the same number */
                                    $text = $options->header_short_count ? str_replace('%1', '%s', __('%1 reviews', 'reviews-showcase-google-places')) : __('Based on %s reviews', 'reviews-showcase-google-places');
                                    ?><div class="wp-google-based"><?php echo $this->based($text, number_format_i18n((int) $place->review_count), $options->header_bold_count); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- markup built and escaped by a View helper ?></div><?php
                                }
                        }
                    };
                    foreach ($this->header_order($options->header_order) as $group) {
                        $parts = $this->header_group($group, $item);
                        echo count($parts) > 1
                            ? '<div class="rpi-flx rpi-row12-center" style="--wrap:wrap;--star-align-self:center' . ($options->header_center ? ';justify-content:center' : '') . '">' . implode('', $parts) . '</div>' // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- markup assembled from escaped parts
                            : implode('', $parts); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from escaped parts
                    }
                    if ($show_powered && !$options->header_platform) $this->grw_powered();
                    if (!$wide) $wr();
                ?></div><?php
                if ($wide) $wr();
            ?></div>
        </div><?php
    }

    private function header_order($order) {
        $def = array('scale', 'name', 'stars', 'based', 'platform');
        $seen = array();
        $groups = array();
        foreach (array_merge(explode(',', (string) $order), $def) as $group) {
            $keys = array_values(array_unique(array_diff(array_intersect(array_map('trim', explode('+', $group)), $def), $seen)));
            if (!$keys) continue;
            $groups[] = $keys;
            $seen = array_merge($seen, $keys);
        }
        return $groups;
    }

    private function header_group($group, $item) {
        $parts = array();
        foreach ($group as $key) {
            ob_start();
            $item($key);
            $html = ob_get_clean();
            if ($html !== '') $parts[] = $html;
        }
        return $parts;
    }

    private function based($text, $count, $bold) {
        $text = esc_html($text);
        if ($bold) {
            // Translations put the count either before its noun ("%s reviews") or after a colon ("Отзывов: %s").
            $text = preg_replace('/%s\s+[^\s%]+|[^\s:]+:\s*%s|%s/u', '<b>$0</b>', $text, 1);
        }
        return str_replace('%s', esc_html($count), $text);
    }

    private function scale($rating, $review_count) {
        if ($rating >= Badge_Live::TOP_RATED_MIN_RATING && $review_count >= Badge_Live::TOP_RATED_MIN_TOTAL) {
            return __('Top rated', 'reviews-showcase-google-places');
        } elseif ($rating > 4.2) {
            return __('Excellent', 'reviews-showcase-google-places');
        } elseif ($rating > 3.7) {
            return __('Great', 'reviews-showcase-google-places');
        } elseif ($rating > 2.7) {
            return __('Good', 'reviews-showcase-google-places');
        } elseif ($rating > 1.7) {
            return __('Fair', 'reviews-showcase-google-places');
        }
        return __('Poor', 'reviews-showcase-google-places');
    }

    function grw_powered($logo_only = false, $cls = '') {
        $label = $logo_only ? 'Google' : __('powered by Google', 'reviews-showcase-google-places');
        ?><div class="wp-google-powered<?php if ($cls) echo ' ' . esc_attr($cls); ?>" role="img" aria-label="<?php echo esc_attr($label); ?>"><?php if (!$logo_only) echo 'powered by '; ?><span class="rpi-goog" aria-hidden="true"></span></div><?php
    }

    function grw_place_reviews($reviews, $options, $is_admin = false, $header = null) {
        $pagination = max(0, (int) $options->pagination);
        ?><div class="rpi-flx rpi-col16"><?php
        $place_id = null;
        $place_url = null;

        $hr = false;
        if (count($reviews) > 0) {
            $i = 0;
            foreach ($reviews as $review) {
                if (!$place_id) {
                    $place_id = $review->biz_id;
                    $place_url = $review->biz_url;
                }
                if ($pagination > 0 && $pagination <= $i++) {
                    $hr = true;
                }
                $this->grw_place_review($review, $hr, $options, $is_admin);
            }
        }
        if (!$place_id && $header) {
            // A feed whose filter matched no review still links to its header place.
            $place_id = self::place_id($header);
            $place_url = empty($header->url) ? null : $header->url;
        }
        ?></div><?php
        if ($pagination > 0 && $hr) {
        ?><a class="wp-google-url" href="#" onclick="return rsgp_next_reviews.call(this, 'wp-google', <?php echo (int) $pagination; ?>);"><?php
            echo esc_html__('More reviews', 'reviews-showcase-google-places');
        ?></a><?php
        } elseif (!empty($place_id)) {
            $reviews_link = $options->google_def_rev_link && !empty($place_url) ? $place_url : 'https://search.google.com/local/reviews?placeid=' . $place_id;
            $this->grw_anchor($reviews_link, 'wp-google-url', __('See All Reviews', 'reviews-showcase-google-places'), $options, __('All reviews', 'reviews-showcase-google-places'));
        }
    }

    function grw_place_review($review, $hr, $options, $is_admin = false) {
        ?><div class="wp-google-review<?php if ($hr) { echo ' wp-google-hide'; } if ($is_admin && $this->hidden_in($review, $options)) { echo ' wp-review-hidden'; } ?>"<?php if ($is_admin) echo $this->hide_attrs($review, $options); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- markup built and escaped by a View helper ?>><?php
            if ($is_admin) echo $this->hide_button($review, $options); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- markup built and escaped by a View helper
            ?><div class="rpi-flx rpi-row12"><?php
                $author_name = empty($review->author_name) ? __('Google User', 'reviews-showcase-google-places') : $review->author_name;
                if (!$options->hide_avatar) {
                    $this->review_photo($review, $options);
                }
                ?><div class="rpi-flx rpi-col4"><?php
                    if (!empty($review->author_url)) {
                        /* translators: %s: the reviewer's name */
                        $aria_label = sprintf(__('%s user profile', 'reviews-showcase-google-places'), $author_name);
                        $this->grw_anchor($review->author_url, 'wp-google-name', $author_name, $options, $aria_label);
                    } else {
                        ?><div class="wp-google-name"><?php echo esc_html($author_name); ?></div><?php
                    }
                    $this->review_time($review, $options);
                    ?><div class="wp-google-feedback">
                        <span class="rpi-stars"<?php echo $this->grw_rating_label($options, $review->rating); ?> style="--rating:<?php echo esc_attr($review->rating); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- markup built and escaped by a View helper ?>"></span><?php
                        if (!empty($review->text)) { ?><span class="wp-google-text"><?php echo $this->text($review->text); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- markup built and escaped by a View helper ?></span><?php }
                    ?></div>
                </div>
            </div><?php
        ?></div><?php
    }

    function grw_slider_review($review, $hr, $options, $is_admin = false, $card = null) {
        $cls = $hr ? ' grw-hide' : '';
        $cls .= $is_admin && $this->hidden_in($review, $options) ? ' wp-review-hidden' : '';
        $inr_cls = $options->hide_backgnd ? "" : " grw-backgnd";
        $inr_cls .= $options->show_round ? " grw-round" : "";
        $inr_cls .= $options->show_shadow ? " grw-shadow" : "";
        if ($card) {
            $card['product']['slot'] = 'rpi-slide grw-review' . $cls;
            $card['product']['frame'] = 'grw-review-inner' . $inr_cls;
            if ($is_admin) $card['product']['slot_attrs'] = function($review) use ($options) { return $this->hide_attrs($review, $options); };
            echo Card_Engine::render($review, $card['model'], $card['product']); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Card_Engine builds its markup from escaped values
            return;
        }
        ?><div class="rpi-slide grw-review<?php echo esc_attr($cls); ?>"<?php if ($is_admin) echo $this->hide_attrs($review, $options); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- markup built and escaped by a View helper ?>>
            <div class="rpi-flx rpi-col12 grw-review-inner<?php echo esc_attr($inr_cls); ?>">
                <div class="rpi-flx rpi-row12-center"><?php
                    $this->review_photo($review, $options);
                    ?><div class="rpi-flx rpi-col6"><?php
                        $this->review_name($review, $options);
                        $this->review_time($review, $options);
                    ?></div>
                </div>
                <span class="rpi-stars"<?php echo $this->grw_rating_label($options, $review->rating); ?> style="--rating:<?php echo esc_attr($review->rating); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- markup built and escaped by a View helper ?>"></span>
                <div class="rpi-flx rpi-col4"><?php
                    $this->review_body($review, $options);
                ?></div><?php
                $this->review_reply($review, $options);
                if ($is_admin) {
                    echo $this->hide_button($review, $options); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- markup built and escaped by a View helper
                }
                echo $this->logo($review->provider); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- markup built and escaped by a View helper
            ?></div>
        </div><?php
    }

    // A widget with a card layout gets the engine's card; its elements are the ones grw_slider_review() prints. A widget of
    // 7.1.5–7.1.6 keeps its preset's layout and variables, which it stored only by the preset's id.
    private function card($options, $is_admin) {
        $preset = empty($options->card_style) ? null : Legacy_Presets::get($options->card_style);
        $layout = empty($options->card_layout) || !is_string($options->card_layout) ? ($preset ? $preset['layout'] : '') : $options->card_layout;
        if ($layout === '') return null;
        try {
            $model = Card_Engine::parse($layout, 'card');
        } catch (\InvalidArgumentException $e) {
            if (!$preset) return null;
            $model = Card_Engine::parse($preset['layout'], 'card');
        }
        $logo = function($review, $o) {
            return $o['logo'] ? ' rpi-logo_after rpi-logo-' . esc_attr($review->provider) : '';
        };
        return array('model' => $model, 'style' => $preset ? Themes::declarations($preset['vars']) : '', 'product' => array(
            'photo' => function($review, $o) use ($options, $logo) {
                return $this->capture('review_photo', $review, $options, trim($logo($review, $o) . ' ' . $o['cls']));
            },
            'name'  => function($review, $o) use ($options, $logo) {
                return $this->capture('review_name', $review, $options, trim('wp-google-name' . $logo($review, $o) . ' ' . $o['cls']));
            },
            'time'  => function($review, $o) use ($options) {
                return $this->capture('review_time', $review, $options, false, $o['cls']);
            },
            // A logo drawn by ::before would clash with the stars' own pseudo-elements, so the stars get a wrapper that carries it.
            'stars' => function($review, $o) use ($options) {
                $stars = '<span class="' . trim('rpi-stars ' . ($o['logo'] ? '' : $o['cls'])) . '"' . $this->grw_rating_label($options, $review->rating) . ' style="--rating:' . $review->rating . '"></span>';
                return $o['logo'] ? '<span class="' . trim('rpi-logo rpi-logo-' . esc_attr($review->provider) . ' ' . $o['cls']) . '">' . $stars . '</span>' : $stars;
            },
            // The admin's hide control rides in the text block: the engine has no slot of its own for it.
            'text'  => function($review, $o) use ($options, $is_admin) {
                return '<div class="' . trim('rpi-flx rpi-col4 ' . $o['cls']) . '">' . $this->capture('review_body', $review, $options, true) .
                    $this->capture('review_reply', $review, $options) . ($is_admin ? $this->hide_button($review, $options) : '') . '</div>';
            },
            'logo'  => function($review, $o) {
                return $this->logo($review->provider, '', $o['cls']);
            },
            'platform' => function($review, $o) {
                return '<span class="' . trim('grw-platform ' . $o['cls']) . '">' . esc_html(ucfirst(empty($review->provider) ? 'google' : $review->provider)) . '</span>';
            },
        ));
    }

    private function capture($method, ...$args) {
        ob_start();
        $this->$method(...$args);
        return ob_get_clean();
    }

    private function author_name($review) {
        return empty($review->author_name) ? __('Google User', 'reviews-showcase-google-places') : $review->author_name;
    }

    private function review_photo($review, $options, $cls = '') {
        if (!empty($options->anonym_avatar)) {
            $this->char_avatar($this->author_name($review), $cls);
            return;
        }
        $default_avatar = RSGP_ASSETS_URL . 'img/guest.png';
        $author_avatar = empty($review->author_avatar) ? $default_avatar : $review->author_avatar;
        if (isset($options->reviewer_avatar_size)) {
            $author_avatar = str_replace(self::G_AVA_SIZE, 's' . $options->reviewer_avatar_size, $author_avatar);
            $default_avatar = str_replace(self::G_AVA_SIZE, 's' . $options->reviewer_avatar_size, $default_avatar);
        }
        /* translators: %s: the reviewer's name */
        $alt = empty($options->aria_label) ? sprintf(__('%s profile picture', 'reviews-showcase-google-places'), $this->author_name($review)) : '';
        $this->grw_image($author_avatar, $alt, $options->lazy_load_img, $default_avatar, '', $cls);
    }

    // The palette and the rule are rpi.View.charAvatar's in the CDN view.js and brb's char_avatar(): one reviewer, one avatar in every product.
    private function char_avatar($name, $cls) {
        $colors = array(array('#d93025', '#f28b82'), array('#e8710a', '#fcc934'), array('#f09300', '#fdd663'), array('#0b8043', '#57bb8a'), array('#00897b', '#4db6ac'),
                        array('#1a73e8', '#7baaf7'), array('#3949ab', '#7986cb'), array('#7b1fa2', '#ba68c8'), array('#c2185b', '#f06292'), array('#455a64', '#90a4ae'));
        $name = trim($name);
        $char = $name === '' ? '?' : mb_substr($name, 0, 1);
        $char = function_exists('mb_strtoupper') ? mb_strtoupper($char) : strtoupper($char);
        $color = $colors[(function_exists('mb_ord') ? mb_ord($char, 'UTF-8') : ord($char)) % count($colors)];
        ?><div class="grw-img-wrap<?php if ($cls) echo ' ' . esc_attr($cls); ?>"><span class="grw-img grw-img-char" style="background:linear-gradient(135deg, <?php echo esc_attr($color[0] . ', ' . $color[1]); ?>)" aria-hidden="true"><?php echo esc_html($char); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- fixed palette values ?></span></div><?php
    }

    private function review_name($review, $options, $cls = 'wp-google-name') {
        $author_name = $this->author_name($review);
        if (!empty($review->author_url) || !empty($review->url)) {
            $url = empty($review->author_url) ? $review->url : $review->author_url;
            /* translators: %s: the reviewer's name */
            $aria_label = sprintf(__('%s user profile', 'reviews-showcase-google-places'), $author_name);
            $this->grw_anchor($url, $cls, $author_name, $options, $aria_label);
        } else {
            ?><div class="<?php echo esc_attr($cls); ?>"><?php echo esc_html($author_name); ?></div><?php
        }
    }

    private function review_body($review, $options, $card = false) {
        ?><div class="wp-google-feedback grw-scroll" <?php if (!$card && !empty($options->slider_text_height)) {?> style="height:<?php echo esc_attr($options->slider_text_height); ?>!important"<?php } ?>>
            <?php if (!empty($review->text)) { ?>
            <span class="wp-google-text"><?php echo $this->text($review->text); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- markup built and escaped by a View helper ?></span>
            <?php } ?>
        </div><?php
        if (isset($options->media) && $options->media && !empty($review->images)) {
        ?><div class="wp-google-img"><?php
            $images = explode(';', $review->images);
            foreach ($images as $img) {
                $thumb_alt = __('Photo from customer review', 'reviews-showcase-google-places');
                ?><img class="rpi-thumb" src="<?php echo esc_url(preg_replace('/(=.*)s\d{2,3}/', '$1s50', $img)); ?>" alt="<?php echo esc_attr($thumb_alt); ?>" loading="lazy"><?php
            }
        ?></div><?php
        }
    }

    private function review_reply($review, $options) {
        if (isset($options->reply) && $options->reply && !empty($review->reply)) {
        ?><div class="wp-google-reply grw-scroll">
            <div>
                <span class="grw-b"><?php echo esc_html__('Response from the owner', 'reviews-showcase-google-places'); ?></span><?php
                $this->review_time($review, $options, true);
            ?></div><?php
            echo $this->text($review->reply); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- markup built and escaped by a View helper
        ?></div><?php
        }
    }

    // The scopes a review is hidden in: on the site (its own flag) or in this widget (the hidden option).
    private function hidden_in($review, $options) {
        return array_keys(array_filter(array('site' => $review->hide != '', 'widget' => isset($options->hidden) && $this->is_hidden($review->id, $options->hidden))));
    }

    private function hide_attrs($review, $options) {
        return ' data-id="' . (int) $review->id . '" data-hidden="' . esc_attr(implode(' ', $this->hidden_in($review, $options))) . '"';
    }

    private function hide_button($review, $options) {
        $hidden = $this->hidden_in($review, $options);
        return '<button type="button" class="grw-rv-hide" data-id="' . (int) $review->id . '" aria-label="' . esc_attr($hidden ? __('Show this review again', 'reviews-showcase-google-places') : __('Hide this review', 'reviews-showcase-google-places')) . '">' . esc_html($hidden ? __('Show', 'reviews-showcase-google-places') : __('Hide', 'reviews-showcase-google-places')) . '</button>';
    }

    // render() strips raw newlines from the whole output, so the text carries them as entities.
    private function text($text) {
        return str_replace(array("\r\n", "\n"), '&#10;', esc_html($text));
    }

    private function review_time($review, $opts, $reply = false, $cls = '') {
        $rt = $reply ? (empty($review->reply_time) ? null : $review->reply_time) : (empty($review->time) ? null : $review->time);
        if (!empty($rt)) {
            $lang = empty($review->lang) ? '' : str_replace('_', '-', $review->lang);
            ?><div class="wp-google-time<?php if ($cls) echo ' ' . esc_attr($cls); ?>" data-time="<?php echo esc_attr($rt); ?>"<?php if ($lang) { ?> data-lang="<?php echo esc_attr($lang); ?>"<?php } ?>><?php
                echo esc_html($this->get_time($rt, $opts));
            ?></div><?php
        }
    }

    private function get_time($rt, $opts) {
        $time_format = empty($opts->time_format) ? null : $opts->time_format;
        $time_int = (int)$rt;
        $time = $time_int > 9999999999 ? (int)($time_int / 1000) : $time_int;

        if (empty($time_format)) {
            // phpcs:ignore WordPress.WP.I18n.TextDomainMismatch,WordPress.WP.I18n.MissingTranslatorsComment -- WordPress's own "%s ago" string, which core already translates
            return sprintf(__('%s ago', 'default'), human_time_diff($time));
        }
        return function_exists('wp_date') ? wp_date($time_format, $time) : date_i18n($time_format, $time);
    }

    function is_hidden($id, $hidden) {
        $ids = array_map('intval', explode(',', $hidden));
        return in_array((int)$id, $ids, true);
    }

    private function logo($provider, $inner = '', $cls = '') {
        return '<span class="rpi-logo rpi-logo-' . esc_attr($provider) . ($cls ? ' ' . esc_attr($cls) : '') . '" aria-hidden="true">' . $inner . '</span>';
    }

    function grw_anchor($url, $class, $text, $options, $aria_label = '', $onclick = '', $after_raw = '') {
        $al = $this->grw_aria_label($options, $aria_label . ($options->open_link || !empty($onclick) ? ' - ' . __('opens in a new window', 'reviews-showcase-google-places') : ''));
        echo '<a href="' . esc_url($url) . '"' . ($class ? ' class="' . esc_attr($class) . '"' : '') . ($options->open_link ? ' target="_blank"' : '') . ' rel="' . ($options->nofollow_link ? 'nofollow ' : '') . 'noopener"' . $al . (empty($onclick) ? '' : ' onclick="' . esc_attr($onclick) . '"') . '>' . esc_html($text) . $after_raw . '</a>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from escaped parts
    }

    function grw_rating_label($options, $rating) {
        /* translators: %s: the star rating, a number from 1 to 5 */
        return $this->grw_aria_label($options, sprintf(__('Rating: %s out of 5', 'reviews-showcase-google-places'), $rating), 'img');
    }

    function grw_aria_label($options, $aria_label, $role = '') {
        return empty($options->aria_label) || empty($aria_label) ? '' : (empty($role) ? '' : ' role="' . esc_attr($role) . '"') . ' aria-label="' . esc_attr($aria_label) . '"';
    }

    function grw_image($src, $alt, $lazy, $def_ava = 'data:image/gif;base64,R0lGODlhAQABAIAAAAAAAP///yH5BAEAAAAALAAAAAABAAEAAAIBRAA7', $atts = '', $cls = '') {
        ?><div class="grw-img-wrap<?php if ($cls) echo ' ' . esc_attr($cls); ?>"><img class="grw-img" src="<?php echo esc_url($src); ?>"<?php if ($lazy) { ?> loading="lazy"<?php } ?> alt="<?php echo esc_attr($alt); ?>" width="50" height="50" onerror="if(this.src!='<?php echo esc_js($def_ava); ?>')this.src='<?php echo esc_js($def_ava); ?>';" <?php echo $atts; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from escaped parts ?>></div><?php
    }
}
