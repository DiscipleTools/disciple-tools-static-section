<?php
/**
 * Plugin Name: Disciple.Tools - Static Section
 * Plugin URI: https://github.com/DiscipleTools/disciple-tools-static-section
 * Description: The Disciple.Tools - Static Section adds a top tab a section to add metrics, resources, or any other HTML content.
 * Version:  1.9
 * Author URI: https://github.com/DiscipleTools
 * Requires at least: 4.7.0
 * (Requires 4.7+ because of the integration of the REST API at 4.7 and the security requirements of this milestone version.)
 * Tested up to: 6.1
 *
 * @package Disciple_Tools
 * @link    https://github.com/DiscipleTools
 * @license GPL-2.0 or later
 *          https://www.gnu.org/licenses/gpl-2.0.html
 *
 * @version 1.1 Adapted to the new menu structure
 * @version 1.4 Added metrics tab option
 * @version 1.8 Fix to multisite subdomain save
 */

if ( ! defined( 'ABSPATH' ) ) { exit; } // Exit if accessed directly

add_action( 'after_setup_theme', function () {
    $required_dt_theme_version = '1.0.4';
    $wp_theme = wp_get_theme();
    $version = $wp_theme->version;
    /*
     * Check if the Disciple.Tools theme is loaded and is the latest required version
     */
    $is_theme_dt = class_exists( 'Disciple_Tools' );
    if ( !$is_theme_dt || version_compare( $version, $required_dt_theme_version, '<' ) ) {
        if ( ! is_multisite() ) {
            add_action('admin_notices', function () {
                ?>
                <div class="notice notice-error notice-static_section is-dismissible" data-notice="static_section">
                    Disciple.Tools Theme not active or not latest version for Static Section plugin.
                </div><?php
            });
        }

        return false;
    }
    /**
     * Load useful function from the theme
     */
    if ( !defined( 'DT_FUNCTIONS_READY' ) ){
        require_once get_template_directory() . '/dt-core/global-functions.php';
    }
    /*
     * Don't load the plugin on every rest request. Only those with the 'sample' namespace
     */
    $is_rest = dt_is_rest();
    if ( !$is_rest || strpos( dt_get_url_path(), 'static-section' ) != false ){
        return Static_Section::instance();
    }
    return false;
} );


/**
 * Class Static_Section
 */
class Static_Section {

    public $token = 'dt_static_section';
    public $title = 'Static Section';
    public $admin_permissions = 'manage_dt';
    public $permissions = [ 'dt_access_contacts', 'view_project_metrics' ];
    public $github_url = 'https://github.com/DiscipleTools/disciple-tools-static-section';
    public $base_slug = 'ss';

    /**  Singleton */
    private static $_instance = null;
    public static function instance() {
        if ( is_null( self::$_instance ) ) {
            self::$_instance = new self();
        }
        return self::$_instance;
    }
    /**
     * Constructor function.
     * @access  public
     * @since   0.1.0
     */
    public function __construct() {
        add_action( 'init', [ $this, 'register_static_section_post_type' ] );
        add_action( 'rest_api_init', [ $this, 'add_api_routes' ] );

        add_filter( 'desktop_navbar_menu_options', [ $this, 'desktop_navbar_menu_options' ], 50 );

        // admin area
        if ( is_admin() ) {
            add_action( 'admin_enqueue_scripts', [ $this, 'admin_scripts' ] );
            add_action( 'admin_menu', [ $this, 'register_menu' ] );
            add_filter( 'plugin_row_meta', [ $this, 'plugin_description_links' ], 10, 4 );
        }

        // ss url
        $url_path = dt_get_url_path( true );
        $tab = get_option( 'dt_static_section_tab' );

        // top
        if ( $this->base_slug === substr( $url_path, 0, 2 ) && ( 'top' === $tab || '' === $tab ) ) {
            add_filter( 'dt_templates_for_urls', [ $this, 'add_url' ] ); // add custom URL
            add_filter( 'dt_metrics_menu', [ $this, 'top_menu' ], 99 );
            add_action( 'wp_enqueue_scripts', [ $this, 'scripts' ], 99 );
        }
        // metrics
        else if ( 'metrics' === substr( $url_path, 0, 7 ) && 'metrics' === $tab ) {
            if ( !$this->has_permission() ){
                return;
            }
            add_filter( 'dt_metrics_menu', [ $this, 'metrics_menu' ], 50, 1 ); //load menu links
            if ( 'metrics/' . $this->base_slug === substr( $url_path, 0, 10 ) ) {
                add_filter( 'dt_templates_for_urls', [ $this, 'add_metrics_url' ] );
                add_action( 'wp_enqueue_scripts', [ $this, 'scripts' ], 99 );
            }
        }
    } // End __construct()

    public function has_permission(){
        $permissions = $this->permissions;
        $pass = count( $permissions ) === 0;
        foreach ( $this->permissions as $permission ){
            if ( current_user_can( $permission ) ){
                $pass = true;
            }
        }
        return $pass;
    }

    /**
     * Filters the array of row meta for each/specific plugin in the Plugins list table.
     * Appends additional links below each/specific plugin on the plugins page.
     *
     * @access  public
     * @param   array       $links_array            An array of the plugin's metadata
     * @param   string      $plugin_file_name       Path to the plugin file
     * @param   array       $plugin_data            An array of plugin data
     * @param   string      $status                 Status of the plugin
     * @return  array       $links_array
     */
    public function plugin_description_links( $links_array, $plugin_file_name, $plugin_data, $status ) {
        if ( strpos( $plugin_file_name, basename( __FILE__ ) ) ) {

            $links_array[] = '<a href="'.esc_url( $this->github_url ). '">Github</a>';
            $links_array[] = '<a href="https://disciple.tools">Disciple.Tools</a>';

        }

        return $links_array;
    }

    /**
     * Loads the subnav page
     * @since 0.1
     */
    public function register_menu() {
        add_submenu_page( 'dt_extensions', $this->title, $this->title, $this->admin_permissions, $this->token, [ $this, 'content' ] );
    }

    /**
     * Menu stub. Replaced when Disciple.Tools Theme fully loads.
     */
    public function extensions_menu() {}

    public function admin_scripts( $hook ) {
        if ( $hook !== 'extensions-d-t_page_dt_static_section' ) {
            return;
        }

        wp_enqueue_editor();
    }
    /**
     * Builds page contents
     * @since 0.1
     */
    public function content() {

        if ( !current_user_can( $this->admin_permissions ) ) { // manage dt is a permission that is specific to Disciple.Tools and allows admins, strategists and dispatchers into the wp-admin
            wp_die( 'You do not have sufficient permissions to access this page.' );
        }

        ?>
        <div class="wrap">
            <h2><?php echo esc_html( $this->title ) ?></h2>
            <div class="wrap">
                <div id="poststuff">
                    <div id="post-body" class="metabox-holder columns-2">
                        <div id="post-body-content">
                            <!-- Main Column -->

                            <?php $this->main_column(); ?>

                            <!-- End Main Column -->
                        </div><!-- end post-body-content -->
                        <div id="postbox-container-1" class="postbox-container">
                            <!-- Right Column -->

                            <?php $this->right_column(); ?>

                            <!-- End Right Column -->
                        </div><!-- postbox-container 1 -->
                        <div id="postbox-container-2" class="postbox-container">
                        </div><!-- postbox-container 2 -->
                    </div><!-- post-body meta box container -->
                </div><!--poststuff end -->
            </div><!-- wrap end -->
        </div><!-- End wrap -->

        <?php
    }

    public function main_column() {

        $ss_post_id = $this->get_ss_post_id();

        $ss_post_id = $this->process_postback( $ss_post_id );

        $ss_title = $this->get_ss_tab_title( $ss_post_id );

        $nav_meta = $this->get_ss_nav_fields( $ss_post_id );

        ?>
        <form method="post">
            <?php wp_nonce_field( 'static-section' . get_current_user_id(), 'static-section-nonce', true, true ) ?>
            <!-- Title -->
            <table class="widefat striped">
                <thead>
                <tr>
                    <th>Tab Title</th>
                    <th></th>
                </tr>
                </thead>
                <tbody>
                <tr>
                    <td>
                        <input name="tab_title" type="text" value="<?php echo ( ! empty( $ss_title ) ) ? esc_html( $ss_title ) : '' ?>" style="width:100%" />
                    </td>
                    <td style="text-align:right;">
                        <button class="button">save</button>
                        <?php if ( ! empty( $ss_title ) ) : ?>
                            <button class="button" name="clear_title" value="true">clear</button>
                        <?php endif; ?>
                    </td>
                </tr>
                </tbody>
            </table>
            <br>
            <!-- End Box -->

        <?php if ( ! empty( $ss_title ) ) : ?>

            <!-- Menu Items -->
            <table class="widefat striped">
                <thead>
                <tr>
                    <th>Menu</th>
                </tr>
                </thead>
                <tbody>
                <tr>
                    <td id="menu-box-wrapper">
                        <!-- Menu Items Container -->
                        <?php
                        if ( ! empty( $nav_meta ) ) {
                            foreach ( $nav_meta as $key => $nav ) {
                                ?>
                                <table class="widefat striped">
                                    <tbody>
                                    <tr>
                                        <td>
                                            Navigation Title<br>
                                            <input name="nav[<?php echo esc_attr( $key ) ?>][title]" value="<?php echo esc_html( $nav['title'] ) ?>" style="width:100%" />
                                        </td>
                                    </tr>
                                    <tr>
                                        <td>
                                            Page Content<br>
                                            <?php wp_editor( $nav['content'], "nav-$key", [
                                                'textarea_name' => "nav[$key][content]",
                                                'media_buttons' => false,
                                            ] ); ?>
                                        </td>
                                    </tr>
                                    <tr style="text-align:right;">
                                        <td>
                                            <button class="button">save</button> <button class="button" name="delete" value="<?php echo esc_attr( $key ) ?>">delete</button>
                                        </td>
                                    </tr>
                                    </tbody>
                                </table>
                                <br>
                                <?php
                            }
                        }
                        ?>
                    </td>
                </tr>
                </tbody>
                <tfoot>
                <tr>
                    <th style="text-align:right;"><a class="button" onclick="add_new_section()">add</a></th>
                </tr>
                </tfoot>
            </table>
            <br>

            <?php endif; // tab title ?>

        </form>
        <!-- End Box -->
        <script>
            function add_new_section() {
                let d = new Date();
                let id = d.getMilliseconds() + Math.round((d).getTime() / 1000);

                document.getElementById('menu-box-wrapper').insertAdjacentHTML('beforeend',
                    `
                    <table class="widefat striped" id="${id}">
                        <tbody>
                        <tr>
                            <td>
                                Navigation Title<br>
                                <input name="new_nav[${id}][title]" style="width:100%" />
                            </td>
                        </tr>
                        <tr>
                            <td>
                                Page Content<br>
                                <textarea id="content-${id}" name="new_nav[${id}][content]" style="width:100%; height:100px;"></textarea>
                            </td>
                        </tr>
                        <tr style="text-align:right;">
                            <td>
                                <button class="button">save</button> <button class="button" onclick="jQuery('#${id}').remove()">delete</button>
                            </td>
                        </tr>
                        </tbody>
                    </table>
                    <br>
                `);

                wp.editor.initialize(`content-${id}`,
                    {
                        mediaButtons: false,
                        tinymce: {
                            toolbar1: 'formatselect,bold,italic,bullist,numlist,blockquote,alignleft,aligncenter,alignright,link,wp_more,spellchecker,fullscreen,wp_adv,code_snippets',
                            toolbar2: 'strikethrough,hr,forecolor,pastetext,removeformat,charmap,outdent,indent,undo,redo,wp_help',
                        },
                        quicktags: true,
                    });
            }

        </script>
        <?php
    }

    public function right_column() {
        $tab = $this->process_tab_postback();
        ?>
        <!-- Box -->
        <form method="post">
            <?php wp_nonce_field( 'section_tab'.get_current_user_id(), 'section_tab' ) ?>
            <table class="widefat striped">
                <thead>
                <tr><th>Tab Location</th></tr>
                </thead>
                <tbody>
                <tr>
                    <td>
                        <select name="section-tab-value">
                            <?php
                            if ( 'metrics' === $tab ) {
                                ?>
                                <option value="metrics" selected>Metrics Nav</option>
                                <?php
                            } else {
                                ?>
                                <option value="top" selected>Top Nav</option>
                                <?php
                            }
                            ?>
                            <option disabled>-------</option>
                            <option value="top">Top Nav</option>
                            <option value="metrics">Metrics Nav</option>
                        </select>
                    </td>
                </tr>
                <tr>
                    <td><button class="button" type="submit">Update</button></td>
                </tr>
                </tbody>
            </table>
        </form>
        <br>
        <table class="widefat striped">
            <thead>
            <tr><th>Instructions</th></tr>
            </thead>
            <tbody>
            <tr>
                <td>
                    <ul>
                        <li>This simple plugin allows you to add a top tab in Disciple.Tools and populate the menu with pages of static content.</li>
                        <li>You can add iframe content (including reports, forms, other websites, and resources) and static HTML content.</li>
                    </ul>
                </td>
            </tr>
            </tbody>
        </table>
        <br>
        <!-- End Box -->
        <?php
    }

    public function process_tab_postback() {
        $tab = get_option( 'dt_static_section_tab' );
        if ( empty( $tab ) ) {
            update_option( 'dt_static_section_tab', 'top' );
        }
        if ( isset( $_POST['section_tab'] )
            && wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['section_tab'] ) ), 'section_tab'.get_current_user_id() )
            && isset( $_POST['section-tab-value'] )
        ) {
            $section = sanitize_text_field( wp_unslash( $_POST['section-tab-value'] ) );
            update_option( 'dt_static_section_tab', $section );
            $tab = $section;
        }
        return $tab;
    }

    public function process_postback( $ss_post_id ) {
        if ( isset( $_POST['static-section-nonce'] )
            && wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['static-section-nonce'] ) ), 'static-section' . get_current_user_id() )
        ) {
            if ( ! $ss_post_id ) {
                $ss_post_id = $this->get_ss_post_id();
            }
            $ss_post_meta = $this->get_ss_post_meta( $ss_post_id );

            dt_write_log( $_POST );

            $current_title = $ss_post_meta['tab_title'] ?? '';
            $new_title = '';
            if ( isset( $_POST['tab_title'] ) && ! empty( $_POST['tab_title'] ) ){
                $new_title = sanitize_text_field( wp_unslash( $_POST['tab_title'] ) ) ?? '';
            }
            if ( $new_title !== $current_title ) {
                update_post_meta( $ss_post_id, 'tab_title', $new_title );
            }
            if ( isset( $_POST['clear_title'] ) ) {
                update_post_meta( $ss_post_id, 'tab_title', false );
            }

            if ( isset( $_POST['new_nav'] ) ) /* process menu items */ {

                // clean the nav input before it is saved (see sanitize_nav_input())
                $nav = $this->sanitize_nav_input( $_POST['new_nav'] ); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- nonce verified at top of process_postback()

                foreach ( $nav as $key => $item ) {
                    if ( empty( $item['title'] ) && empty( $item['content'] ) ) {
                        continue;
                    }
                    add_post_meta( $ss_post_id, 'nav_menu_title_'.$key, $item['title'], true );
                    add_post_meta( $ss_post_id, 'nav_menu_content_'.$key, $item['content'], true );
                }
            }
            if ( isset( $_POST['nav'] ) ) /* process menu items */ {

                // see sanitize_nav_input() — titles reduced to
                // plain text, content kept as rich HTML only for unfiltered_html users, else kses.
                $nav = $this->sanitize_nav_input( $_POST['nav'] ); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- nonce verified at top of process_postback()

                foreach ( $nav as $key => $item ) {
                    if ( empty( $item['title'] ) && empty( $item['content'] ) ) {
                        continue;
                    }
                    update_post_meta( $ss_post_id, 'nav_menu_title_'.$key, $item['title'] );
                    update_post_meta( $ss_post_id, 'nav_menu_content_'.$key, $item['content'] );
                }
            }
            if ( isset( $_POST['delete'] ) ) /* process menu items */ {
                $delete_id = sanitize_text_field( wp_unslash( $_POST['delete'] ) );

                delete_post_meta( $ss_post_id, 'nav_menu_title_'.$delete_id );
                delete_post_meta( $ss_post_id, 'nav_menu_content_'.$delete_id );
            }
        }
        return $ss_post_id;
    }

    /**
     * Sanitize the nav menu items submitted via $_POST before they are stored as post meta.
     *
     * Titles are always reduced to plain text (they are rendered as menu labels). Content preserves rich HTML — including the iframes the plugin is designed to
     * host (README US-3: Google DataStudio embeds) — as raw HTML only for users holding the
     * `unfiltered_html` capability (administrators), mirroring WordPress core's own
     * wp_filter_post_kses() behaviour. Lower-privileged `manage_dt` staff (e.g. dispatchers/
     * strategists) do NOT hold unfiltered_html, so their content is run through wp_kses() with the
     * custom allowlist in allowed_nav_html(): this KEEPS <iframe> (and ordinary formatting) so the
     * builder-intended embed feature still works for them, while wp_kses still DROPS <script>, inline
     * on* event handlers and any tag/attr absent from the allowlist. wp_kses additionally runs the
     * iframe/a/img src/href through wp_kses_bad_protocol() (default wp_allowed_protocols()), so
     * javascript: / data: URIs are stripped too. wp_kses_post() was NOT used here because it has no
     * <iframe> in $allowedposttags and would strip the plugin's primary content type.
     *
     * Values are returned still slashed because add_post_meta()/update_post_meta() call wp_unslash()
     * on the value as it is written, so the slash contract must be preserved here.
     *
     * @param mixed $items Raw $_POST['nav'] / $_POST['new_nav'] payload.
     * @return array Sanitized [ item_key => [ 'title' => .., 'content' => .. ] ].
     */
    private function sanitize_nav_input( $items ) {
        if ( ! is_array( $items ) ) {
            return [];
        }
        $allow_html = current_user_can( 'unfiltered_html' );
        $clean = [];
        foreach ( $items as $item_key => $fields ) {
            if ( ! is_array( $fields ) ) {
                continue;
            }
            // The item key becomes part of the meta key and is printed into the menu markup, so keep it to the
            // plain ids the editor generates (letters, digits, dash, underscore).
            $item_key = preg_replace( '/[^A-Za-z0-9_-]/', '', (string) $item_key );
            if ( '' === $item_key ) {
                continue;
            }
            $row = [];
            foreach ( $fields as $field => $value ) {
                if ( ! is_string( $value ) ) {
                    continue;
                }
                if ( 'content' === $field ) {
                    // admins (unfiltered_html) keep raw HTML;
                    // everyone else goes through wp_kses() with allowed_nav_html(), which permits
                    // <iframe> + safe formatting (builder-intent US-3) but strips <script>, on*
                    // handlers and javascript:/data: URIs.
                    $row[ $field ] = $allow_html
                        ? $value
                        : wp_slash( wp_kses( wp_unslash( $value ), $this->allowed_nav_html() ) );
                } else {
                    $row[ $field ] = wp_slash( sanitize_text_field( wp_unslash( $value ) ) );
                }
            }
            $clean[ $item_key ] = $row;
        }
        return $clean;
    }

    /**
     * Allowlist of HTML tags/attributes permitted in nav content for non-`unfiltered_html` authors.
     *
     * this is the wp_kses() allowlist used for lower-privileged
     * `manage_dt` staff. It deliberately PERMITS <iframe> (with only the layout/embed attributes
     * that DataStudio-style embeds need) plus ordinary rich-text formatting, so the builder-intended
     * embed feature keeps working for strategists/dispatchers/dt_admin. It does NOT list <script>,
     * <object>, <embed>, <form>, <style>, or any on* event-handler attribute, so wp_kses strips
     * those. iframe/img `src` and anchor `href` are URI attributes, so wp_kses passes them through
     * wp_kses_bad_protocol() against wp_allowed_protocols(), dropping javascript:/data: URIs.
     *
     * @return array wp_kses-style allowed_html map.
     */
    private function allowed_nav_html() {
        $common = [
            'style' => true,
            'class' => true,
            'id'    => true,
        ];
        return [
            'iframe'     => [
                'src'             => true,
                'width'           => true,
                'height'          => true,
                'frameborder'     => true,
                'allow'           => true,
                'allowfullscreen' => true,
                'style'           => true,
                'class'           => true,
                'name'            => true,
                'scrolling'       => true,
                'sandbox'         => true,
                'loading'         => true,
                'title'           => true,
            ],
            'p'          => $common,
            'br'         => [],
            'hr'         => [],
            'b'          => $common,
            'strong'     => $common,
            'i'          => $common,
            'em'         => $common,
            'u'          => $common,
            'a'          => [
                'href'   => true,
                'title'  => true,
                'target' => true,
                'rel'    => true,
            ],
            'ul'         => $common,
            'ol'         => $common,
            'li'         => $common,
            'h1'         => $common,
            'h2'         => $common,
            'h3'         => $common,
            'h4'         => $common,
            'h5'         => $common,
            'h6'         => $common,
            'span'       => [
                'style' => true,
                'class' => true,
                'id'    => true,
            ],
            'div'        => [
                'style' => true,
                'class' => true,
                'id'    => true,
            ],
            'img'        => [
                'src'    => true,
                'alt'    => true,
                'width'  => true,
                'height' => true,
                'style'  => true,
                'class'  => true,
            ],
            'table'      => $common,
            'thead'      => $common,
            'tbody'      => $common,
            'tr'         => $common,
            'td'         => $common,
            'th'         => $common,
            'blockquote' => $common,
            'code'       => $common,
            'pre'        => $common,
        ];
    }

    public function get_ss_post_id() {
        // gets the post_id for the static section post. This one record is the primary storage for all sections through the meta data.
        global $wpdb;
        $ss_post_id = $wpdb->get_var( $wpdb->prepare( "SELECT ID FROM $wpdb->posts WHERE post_type = %s AND post_title = %s", $this->token, $this->token ) );
        if ( ! $ss_post_id ) {
            $ss_post_id = wp_insert_post([
                'post_title' => $this->token,
                'post_type' => $this->token,
                'post_status' => $this->token,
                'comment_status' => 'closed',
                'ping_status' => 'closed',
                'meta_input' => [
                    'tab_title' => '',
                ],
            ]);
        }
        return $ss_post_id;
    }

    public function get_ss_tab_title( $ss_post_id = null ) {
        if ( ! $ss_post_id ) {
            $ss_post_id = $this->get_ss_post_id();
        }
        return get_post_meta( $ss_post_id, 'tab_title', true );
    }

    public function get_ss_nav_ids( $ss_post_id = null ) {
        if ( ! $ss_post_id ) {
            $ss_post_id = $this->get_ss_post_id();
        }
        $ss_post_meta = $this->get_ss_post_meta( $ss_post_id );
        $nav_meta = [];

        foreach ( $ss_post_meta as $key => $item ) {
            if ( substr( $key, 0, 15 ) === 'nav_menu_title_' ) {
                $i = str_replace( 'nav_menu_title_', '', $key );
                $nav_meta[] = $i;
            }
            if ( substr( $key, 0, 17 ) === 'nav_menu_content_' ) {
                $i = str_replace( 'nav_menu_content_', '', $key );
                $nav_meta[] = true;
            }
        }

        return array_unique( $nav_meta );
    }

    public function get_ss_post_meta( $ss_post_id = null ) {
        if ( ! $ss_post_id ) {
            $ss_post_id = $this->get_ss_post_id();
        }

        $ss_post_meta = array_map( function ( $a ) {
            return maybe_unserialize( $a[0] );
        }, get_post_meta( $ss_post_id ) );

        if ( ! isset( $ss_post_meta['tab_title'] ) ) {
            $ss_post_meta['tab_title'] = '';
        }
        return $ss_post_meta;
    }

    public function get_ss_content( $ss_key ) {
        $ss_key = sanitize_text_field( wp_unslash( $ss_key ) );
        return get_post_meta( $this->get_ss_post_id(), 'nav_menu_content_' . $ss_key, true );
    }

    public function get_ss_nav_fields( $ss_post_id = null ) {
        if ( $ss_post_id ) {
            $ss_post_id = $this->get_ss_post_id();
        }
        $ss_post_meta = $this->get_ss_post_meta( $ss_post_id );
        $nav_meta = [];

        foreach ( $ss_post_meta as $key => $item ) {
            if ( substr( $key, 0, 15 ) === 'nav_menu_title_' ) {
                $i = str_replace( 'nav_menu_title_', '', $key );
                $nav_meta[$i]['title'] = $item;
            }
            if ( substr( $key, 0, 17 ) === 'nav_menu_content_' ) {
                $i = str_replace( 'nav_menu_content_', '', $key );
                $nav_meta[$i]['content'] = $item;
            }
        }

        return $nav_meta;
    }

    public function register_static_section_post_type() {
        $args = [
            'public'    => false,
        ];
        register_post_type( $this->token, $args );
    }

    public function top_menu( $content ) {
        $nav_menu = $this->get_ss_nav_fields();
        if ( ! empty( $nav_menu ) ) {
            foreach ( $nav_menu as $key => $item ) {
                $content .= '<li class="'. esc_attr( $key ) .'"><a href="'. esc_url_raw( site_url( '/ss/' ) ) . '#' . esc_attr( $key ) . '" onclick="load_static_section_content('. esc_attr( wp_json_encode( (string) $key ) ) .')">' .  esc_html( $item['title'] ) . '</a></li>';
            }
        }

        return $content;
    }

    public function metrics_menu( $content ) {
        $pid = $this->get_ss_post_id();
        $title = $this->get_ss_tab_title( $pid );
        $nav_menu = $this->get_ss_nav_fields();

        $content .= '
            <li><a href="'. site_url( '/metrics/'. $this->base_slug .'/' ) .'">'.$title.'</a>
                <ul class="menu vertical nested" id="' . $this->base_slug . '-menu">';

        if ( ! empty( $nav_menu ) ) {
            foreach ( $nav_menu as $key => $item ) {
                $content .= '<li class="'. esc_attr( $key ) .'"><a href="'. esc_url_raw( site_url( '/metrics/'. $this->base_slug . '/' ) ) . '#' . esc_attr( $key ) . '" onclick="load_static_section_content('. esc_attr( wp_json_encode( (string) $key ) ) .')">' .  esc_html( $item['title'] ) . '</a></li>';
            }
        }

        $content .= '</ul></li>';

        return $content;
    }

    public function scripts() {
        wp_enqueue_script( 'dt_ss',
            plugin_dir_url( __FILE__ ) . 'static.js',
            [ 'jquery' ],
            filemtime( plugin_dir_path( __FILE__ ). 'static.js' ),
        true );

        wp_localize_script(
            'dt_ss',
            'dtStatic',
            [
                'root' => esc_url_raw( rest_url() ),
                'plugin_uri' => plugin_dir_url( __FILE__ ),
                'nonce' => wp_create_nonce( 'wp_rest' ),
                'current_user_id' => get_current_user_id(),
                'nav_ids' => $this->get_ss_nav_ids(),
            ]
        );
    }

    public function add_api_routes() {
        $namespace = 'static-section/v1';

        register_rest_route(
            $namespace, '/content', [
                [
                    'methods'  => WP_REST_Server::CREATABLE,
                    'callback' => [ $this, 'content_endpoint' ],
                    'permission_callback' => '__return_true',
                ],
            ]
        );
    }

    public function content_endpoint( WP_REST_Request $request ) {
        $params = $request->get_json_params();
        if ( ! isset( $params['id'] ) ) {
            return new WP_Error( __METHOD__, 'Missing Parameters', [ 'status' => 403 ] );
        }

        return $this->get_ss_content( $params['id'] );
    }

    public function add_url( $template_for_url ) {
        $template_for_url['ss'] = 'template-metrics.php';
        return $template_for_url;
    }

    public function add_metrics_url( $template_for_url ) {
        $template_for_url['metrics/ss'] = 'template-metrics.php';
        return $template_for_url;
    }

    public function top_nav() {
        $tab = get_option( 'dt_static_section_tab' );
        if ( 'top' === $tab || '' === $tab ) {
            ?><li><a href="<?php echo esc_url( site_url( '/ss/' ) ); ?>"><?php echo esc_html( $this->get_ss_tab_title() ); ?></a></li><?php
        }
    }

    public function desktop_navbar_menu_options( $tabs ) {
        $tab = get_option( 'dt_static_section_tab' );
        if ( 'top' === $tab || '' === $tab ) {
            $tabs['ss'] = [
                'link' => esc_url( site_url( '/ss/' ) ),
                'label' => esc_html( $this->get_ss_tab_title() ),
                'icon' => '',
                'hidden' => false,
                'submenu' => [],
            ];
        }
        return $tabs;
    }

    /**
     * Method that runs only when the plugin is activated.
     *
     * @since  0.1
     * @access public
     * @return void
     */
    public static function activation() {
        update_option( 'dt_static_section_tab', 'top' );
    }

    /**
     * Method that runs only when the plugin is deactivated.
     *
     * @since  0.1
     * @access public
     * @return void
     */
    public static function deactivation() {
        delete_option( 'dt_static_section_tab' );
    }

    /**
     * Magic method to output a string if trying to use the object as a string.
     *
     * @since  0.1
     * @access public
     * @return string
     */
    public function __toString() {
        return $this->token;
    }

    /**
     * Magic method to keep the object from being cloned.
     *
     * @since  0.1
     * @access public
     * @return void
     */
    public function __clone() {
        _doing_it_wrong( __FUNCTION__, esc_html( 'Whoah, partner!' ), '0.1' );
    }

    /**
     * Magic method to keep the object from being unserialized.
     *
     * @since  0.1
     * @access public
     * @return void
     */
    public function __wakeup() {
        _doing_it_wrong( __FUNCTION__, esc_html( 'Whoah, partner!' ), '0.1' );
    }

    /**
     * Magic method to prevent a fatal error when calling a method that doesn't exist.
     *
     * @param string $method
     * @param array $args
     *
     * @return null
     * @since  0.1
     * @access public
     */
    public function __call( $method = '', $args = [] ) {
        // @codingStandardsIgnoreLine
        _doing_it_wrong( __FUNCTION__, esc_html('Whoah, partner!'), '0.1' );
        unset( $method, $args );
        return null;
    }
}

// Register activation hook.
register_activation_hook( __FILE__, [ 'Static_Section', 'activation' ] );
register_deactivation_hook( __FILE__, [ 'Static_Section', 'deactivation' ] );


/**
 * Check for plugin updates even when the active theme is not Disciple.Tools
 *
 * Below is the publicly hosted .json file that carries the version information. This file can be hosted
 * anywhere as long as it is publicly accessible. You can download the version file listed below and use it as
 * a template.
 * Also, see the instructions for version updating to understand the steps involved.
 * @see https://github.com/DiscipleTools/disciple-tools-version-control/wiki/How-to-Update-the-Starter-Plugin
 */
add_action( 'plugins_loaded', function () {
    if ( is_admin() && ( !( is_multisite() && class_exists( 'DT_Multisite' ) ) || wp_doing_cron() ) ){
        if ( ! class_exists( 'Puc_v4_Factory' ) ) {
            // find the Disciple.Tools theme and load the plugin update checker.
            foreach ( wp_get_themes() as $theme ){
                if ( $theme->get( 'TextDomain' ) === 'disciple_tools' && file_exists( $theme->get_stylesheet_directory() . '/dt-core/libraries/plugin-update-checker/plugin-update-checker.php' ) ){
                    require $theme->get_stylesheet_directory() . '/dt-core/libraries/plugin-update-checker/plugin-update-checker.php';
                }
            }
        }
        if ( class_exists( 'Puc_v4_Factory' ) ){
            $hosted_json = 'https://raw.githubusercontent.com/DiscipleTools/disciple-tools-static-section/master/version-control.json';
            Puc_v4_Factory::buildUpdateChecker(
                $hosted_json,
                __FILE__,
                'static-section'
            );
        }
    }
});
