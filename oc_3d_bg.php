<?php
/**
 * Plugin Name: OC 3D Background
 * Description: Fullscreen Three.js 3D background with glitter sweep
 * Version: 1.3.2
 * Author: Hassan
 */

if (!defined('ABSPATH')) exit;

class OC3D_Background {
  const OPT = 'oc3dbg_options';
  const OPT_GROUP = 'oc3dbg_group';

  public function __construct() {
    add_action('admin_menu', array($this, 'admin_menu'));
    add_action('admin_init', array($this, 'register_settings'));
    add_action('admin_enqueue_scripts', array($this, 'admin_assets'));
    add_action('wp_enqueue_scripts', array($this, 'front_assets'));
    add_action('wp_head', array($this, 'import_map'), 1);
    add_action('wp_body_open', array($this, 'inject_canvas'));
    add_action('wp_footer', array($this, 'fallback_canvas'), 1);
    add_shortcode('oc_3d_background', array($this, 'shortcode'));
  }

  public static function defaults() {
    return array(
      'auto_inject' => 1,
      'home_only' => 0,
      'model_url' => plugins_url('OCS1.glb', __FILE__),
      'bg_mode' => 'white',
      'bg_color' => '#ffffff',
      'pos_x' => 0.0,
      'pos_y' => 0.0,
      'pos_z' => 0.0,
      'rot_x' => 0.0,
      'rot_y' => 0.0,
      'rot_z' => 0.0,
      'scale' => 1.0,
      'front_facing' => 1,
      'rotate_x' => 0.0,
      'rotate_y' => 0.0,
      'material_override' => 1,
      'mat_color' => '#ffffff',
      'mat_roughness' => 0.18,
      'mat_metalness' => 0.0,
      'mat_clearcoat' => 0.85,
      'mat_clearcoat_r' => 0.30,
      'glitter_min' => 9,
      'glitter_max' => 16,
      'glitter_duration' => 1200,
      'glitter_intensity' => 1.2,
      'glitter_pos_x' => 0.0,
      'glitter_pos_y' => 0.0,
      'glitter_pos_z' => 0.0,
      'glitter_rot_x' => 0.0,
      'glitter_rot_y' => 0.0,
      'glitter_rot_z' => 0.0,
      'exposure' => 1.25,
      'key_int' => 1.8,
      'fill_int' => 0.55,
      'rim_int' => 0.9,
      'hemi_int' => 0.9,
    );
  }

  public function admin_menu() {
    add_options_page('OC 3D Background', 'OC 3D Background', 'manage_options', 'oc3dbg', array($this, 'settings_page'));
  }

  public function register_settings() {
    register_setting(self::OPT_GROUP, self::OPT, array($this, 'sanitize'));

    add_settings_section('oc3dbg_main', 'General', '__return_false', 'oc3dbg');
    add_settings_section('oc3dbg_model', 'Model', '__return_false', 'oc3dbg');
    add_settings_section('oc3dbg_mat', 'Material Override', '__return_false', 'oc3dbg');
    add_settings_section('oc3dbg_bg', 'Background', '__return_false', 'oc3dbg');
    add_settings_section('oc3dbg_glitter', 'Glitter Sweep', '__return_false', 'oc3dbg');
    add_settings_section('oc3dbg_xform', 'Transform', '__return_false', 'oc3dbg');
    add_settings_section('oc3dbg_light', 'Lighting & Exposure', '__return_false', 'oc3dbg');

    $this->add_field('auto_inject', 'Auto-inject canvas', 'checkbox', array(), 'oc3dbg_main');
    $this->add_field('home_only', 'Only on Front Page', 'checkbox', array(), 'oc3dbg_main');
    $this->add_field('model_url', 'Model URL (GLB)', 'media', array(), 'oc3dbg_model');
    $this->add_field('front_facing', 'Keep model front-facing', 'checkbox', array(), 'oc3dbg_model');
    $this->add_field('rotate_x', 'Rotate speed X', 'number', array('step' => '0.0001'), 'oc3dbg_model');
    $this->add_field('rotate_y', 'Rotate speed Y', 'number', array('step' => '0.0001'), 'oc3dbg_model');
    $this->add_field('material_override', 'Force white material', 'checkbox', array(), 'oc3dbg_mat');
    $this->add_field('mat_color', 'Color', 'color', array(), 'oc3dbg_mat');
    $this->add_field('mat_roughness', 'Roughness', 'number', array('step' => '0.01', 'min' => '0', 'max' => '1'), 'oc3dbg_mat');
    $this->add_field('mat_metalness', 'Metalness', 'number', array('step' => '0.01', 'min' => '0', 'max' => '1'), 'oc3dbg_mat');
    $this->add_field('mat_clearcoat', 'Clearcoat', 'number', array('step' => '0.01', 'min' => '0', 'max' => '1'), 'oc3dbg_mat');
    $this->add_field('mat_clearcoat_r', 'Clearcoat Roughness', 'number', array('step' => '0.01', 'min' => '0', 'max' => '1'), 'oc3dbg_mat');
    $this->add_field('bg_mode', 'Mode', 'select', array('options' => array('white' => 'Pure White', 'stone' => 'Stone White')), 'oc3dbg_bg');
    $this->add_field('bg_color', 'Base color', 'color', array(), 'oc3dbg_bg');
    $this->add_field('glitter_min', 'Interval Min (sec)', 'number', array('step' => '1', 'min' => '0'), 'oc3dbg_glitter');
    $this->add_field('glitter_max', 'Interval Max (sec)', 'number', array('step' => '1', 'min' => '0'), 'oc3dbg_glitter');
    $this->add_field('glitter_duration', 'Duration (ms)', 'number', array('step' => '10', 'min' => '100'), 'oc3dbg_glitter');
    $this->add_field('glitter_intensity', 'Intensity', 'number', array('step' => '0.1', 'min' => '0', 'max' => '50'), 'oc3dbg_glitter');
    $this->add_field('glitter_pos_x', 'Position X', 'number', array('step' => '0.01'), 'oc3dbg_glitter');
    $this->add_field('glitter_pos_y', 'Position Y', 'number', array('step' => '0.01'), 'oc3dbg_glitter');
    $this->add_field('glitter_pos_z', 'Position Z', 'number', array('step' => '0.01'), 'oc3dbg_glitter');
    $this->add_field('glitter_rot_x', 'Rotation X', 'number', array('step' => '0.01'), 'oc3dbg_glitter');
    $this->add_field('glitter_rot_y', 'Rotation Y', 'number', array('step' => '0.01'), 'oc3dbg_glitter');
    $this->add_field('glitter_rot_z', 'Rotation Z', 'number', array('step' => '0.01'), 'oc3dbg_glitter');
    $this->add_field('pos_x', 'Position X', 'number', array('step' => '0.01'), 'oc3dbg_xform');
    $this->add_field('pos_y', 'Position Y', 'number', array('step' => '0.01'), 'oc3dbg_xform');
    $this->add_field('pos_z', 'Position Z', 'number', array('step' => '0.01'), 'oc3dbg_xform');
    $this->add_field('rot_x', 'Rotation X', 'number', array('step' => '0.01'), 'oc3dbg_xform');
    $this->add_field('rot_y', 'Rotation Y', 'number', array('step' => '0.01'), 'oc3dbg_xform');
    $this->add_field('rot_z', 'Rotation Z', 'number', array('step' => '0.01'), 'oc3dbg_xform');
    $this->add_field('scale', 'Scale', 'number', array('step' => '0.01', 'min' => '0.01'), 'oc3dbg_xform');
    $this->add_field('exposure', 'Exposure', 'number', array('step' => '0.01', 'min' => '0.1', 'max' => '3'), 'oc3dbg_light');
    $this->add_field('hemi_int', 'Hemisphere', 'number', array('step' => '0.05', 'min' => '0', 'max' => '3'), 'oc3dbg_light');
    $this->add_field('key_int', 'Key Light', 'number', array('step' => '0.05', 'min' => '0', 'max' => '5'), 'oc3dbg_light');
    $this->add_field('fill_int', 'Fill Light', 'number', array('step' => '0.05', 'min' => '0', 'max' => '3'), 'oc3dbg_light');
    $this->add_field('rim_int', 'Rim Light', 'number', array('step' => '0.05', 'min' => '0', 'max' => '3'), 'oc3dbg_light');
  }

  private function add_field($key, $label, $type, $attrs = array(), $section = null) {
    if ($section === null && is_string($attrs) && strpos($attrs, 'oc3dbg_') === 0) {
      $section = $attrs;
      $attrs = array();
    }
    if ($section === null) {
      $section = 'oc3dbg_main';
    }
    add_settings_field($key, esc_html($label), array($this, 'render_field'), 'oc3dbg', $section, array('key' => $key, 'type' => $type, 'attrs' => $attrs));
  }

  public function sanitize($in) {
    $d = self::defaults();
    $out = array();
    foreach ($d as $k => $v) {
      if (in_array($k, array('auto_inject', 'home_only', 'front_facing', 'material_override'), true)) {
        $out[$k] = empty($in[$k]) ? 0 : 1;
      } elseif ($k === 'model_url') {
        $out[$k] = esc_url_raw(isset($in[$k]) ? $in[$k] : $v);
      } elseif ($k === 'bg_mode') {
        $val = isset($in[$k]) ? $in[$k] : $v;
        $out[$k] = in_array($val, array('white', 'stone'), true) ? $val : 'white';
      } elseif (is_numeric($v)) {
        $out[$k] = floatval(isset($in[$k]) ? $in[$k] : $v);
      } else {
        $out[$k] = sanitize_text_field(isset($in[$k]) ? $in[$k] : $v);
      }
    }
    return $out;
  }

  public function render_field($args) {
    $opt = wp_parse_args(get_option(self::OPT, array()), self::defaults());
    $k = $args['key'];
    $t = $args['type'];
    $attrs = $args['attrs'];
    $val = isset($opt[$k]) ? $opt[$k] : '';
    $attr_html = '';
    
    foreach ((array)$attrs as $ak => $av) {
      $attr_html .= ' ' . esc_attr($ak) . '="' . esc_attr($av) . '"';
    }

    switch ($t) {
      case 'checkbox':
        printf('<label><input type="checkbox" name="%s[%s]" value="1" %s></label>', esc_attr(self::OPT), esc_attr($k), checked($val, 1, false));
        break;
      case 'number':
        printf('<input type="number" name="%s[%s]" value="%s"%s>', esc_attr(self::OPT), esc_attr($k), esc_attr($val), $attr_html);
        break;
      case 'color':
        printf('<input type="text" class="oc3dbg-color" name="%s[%s]" value="%s">', esc_attr(self::OPT), esc_attr($k), esc_attr($val));
        break;
      case 'select':
        echo '<select name="' . esc_attr(self::OPT) . '[' . esc_attr($k) . ']">';
        $options = isset($attrs['options']) ? $attrs['options'] : array();
        foreach ($options as $vk => $label) {
          echo '<option value="' . esc_attr($vk) . '" ' . selected($val, $vk, false) . '>' . esc_html($label) . '</option>';
        }
        echo '</select>';
        break;
      case 'media':
        printf('<input type="url" id="oc3dbg-model" name="%s[%s]" value="%s" style="width:60%%"> <button class="button oc3dbg-media">Choose GLB</button><br><small>Paste URL or choose from Media Library</small>', esc_attr(self::OPT), esc_attr($k), esc_attr($val));
        break;
      default:
        printf('<input type="text" name="%s[%s]" value="%s"%s>', esc_attr(self::OPT), esc_attr($k), esc_attr($val), $attr_html);
    }
  }

  public function settings_page() {
    echo '<div class="wrap"><h1>OC 3D Background</h1><form method="post" action="options.php">';
    settings_fields(self::OPT_GROUP);
    do_settings_sections('oc3dbg');
    submit_button();
    echo '</form></div>';
  }

  public function admin_assets($hook) {
    if ($hook !== 'settings_page_oc3dbg') {
      return;
    }
    wp_enqueue_media();
    wp_enqueue_script('wp-color-picker');
    wp_enqueue_style('wp-color-picker');
    
    $inline_js = "jQuery(function($){";
    $inline_js .= "$('.oc3dbg-color').wpColorPicker();";
    $inline_js .= "$('.oc3dbg-media').on('click',function(e){";
    $inline_js .= "e.preventDefault();";
    $inline_js .= "const f=wp.media({title:'Select GLB',button:{text:'Use this file'},multiple:false});";
    $inline_js .= "f.on('select',function(){";
    $inline_js .= "$('#oc3dbg-model').val(f.state().get('selection').first().toJSON().url);";
    $inline_js .= "});";
    $inline_js .= "f.open();";
    $inline_js .= "});";
    $inline_js .= "});";
    
    wp_add_inline_script('wp-color-picker', $inline_js);
  }

  public function import_map() {
    if (!class_exists('OC_Image_Flow')) {
      echo '<script type="importmap">{"imports":{"three":"https://unpkg.com/three@0.160.0/build/three.module.js"}}</script>';
    }
  }

  public function front_assets() {
    $opt = wp_parse_args(get_option(self::OPT, array()), self::defaults());

    $style = '*{box-sizing:border-box;}';
    $style .= 'html{background:#ffffff!important;background-color:#ffffff!important;}';
    $style .= 'body{margin:0;padding:0;background:#ffffff!important;background-color:#ffffff!important;min-height:100vh;}';
    $style .= 'body.oc3d-active{background:#ffffff!important;}';
    $style .= '.site,.site-content,.wp-site-blocks,.wp-block-group,.container,.wrap,header,.wp-block-template-part,.wp-block-navigation{background:transparent!important;}';
    $style .= '#oc3d-wrap{position:fixed;top:0;left:0;right:0;bottom:0;width:100vw;height:100vh;z-index:0;pointer-events:none;background-color:#ffffff!important;overflow:hidden;}';
    $style .= '#oc3d-canvas{position:absolute;top:0;left:0;width:100%!important;height:100%!important;display:block;background-color:#ffffff!important;}';
    $style .= 'main,.site,.site-content,.wp-site-blocks{position:relative;z-index:1;}';
    $style .= '#wpadminbar{position:fixed;z-index:99999;}';
    $style .= '@media(max-width:767px){#oc3d-wrap,#oc3d-canvas{width:100%!important;height:100%!important;}}';
    
    if ($opt['bg_mode'] === 'stone') {
      $style .= 'body.oc3d-active::before{content:\'\';position:fixed;top:0;left:0;right:0;bottom:0;width:100%;height:100%;z-index:-1;pointer-events:none;';
      $style .= 'background:radial-gradient(1000px 1000px at 10% 20%,rgba(0,0,0,.03),transparent 60%),';
      $style .= 'radial-gradient(800px 800px at 80% 40%,rgba(0,0,0,.025),transparent 60%),';
      $style .= 'radial-gradient(1200px 1200px at 50% 90%,rgba(0,0,0,.02),transparent 60%);';
      $style .= 'mix-blend-mode:multiply;}';
    }
    
    wp_register_style('oc3dbg-style', false);
    wp_enqueue_style('oc3dbg-style');
    wp_add_inline_style('oc3dbg-style', $style);

    wp_register_script('oc3dbg-script', plugins_url('oc_3d.js', __FILE__), array(), '1.3.2', true);
    
    add_filter('script_loader_tag', array($this, 'make_module'), 10, 3);

    wp_localize_script('oc3dbg-script', 'OC3DBG', array(
      'enableOnHomeOnly' => (bool)$opt['home_only'],
      'autoInject' => (bool)$opt['auto_inject'],
      'modelUrl' => esc_url($opt['model_url']),
      'bgColor' => '#ffffff',
      'bgMode' => $opt['bg_mode'],
      'transform' => array(
        'pos' => array((float)$opt['pos_x'], (float)$opt['pos_y'], (float)$opt['pos_z']),
        'rot' => array((float)$opt['rot_x'], (float)$opt['rot_y'], (float)$opt['rot_z']),
        'scale' => (float)$opt['scale']
      ),
      'frontFacing' => (bool)$opt['front_facing'],
      'rotateX' => (float)$opt['rotate_x'],
      'rotateY' => (float)$opt['rotate_y'],
      'materialOverride' => (bool)$opt['material_override'],
      'mat' => array(
        'color' => '#ffffff',
        'roughness' => (float)$opt['mat_roughness'],
        'metalness' => (float)$opt['mat_metalness'],
        'clearcoat' => (float)$opt['mat_clearcoat'],
        'clearcoatRoughness' => (float)$opt['mat_clearcoat_r']
      ),
      'glitter' => array(
        'min' => (int)$opt['glitter_min'],
        'max' => (int)$opt['glitter_max'],
        'duration' => (int)$opt['glitter_duration'],
        'intensity' => (float)$opt['glitter_intensity'],
        'pos' => array((float)$opt['glitter_pos_x'], (float)$opt['glitter_pos_y'], (float)$opt['glitter_pos_z']),
        'rot' => array((float)$opt['glitter_rot_x'], (float)$opt['glitter_rot_y'], (float)$opt['glitter_rot_z'])
      ),
      'lighting' => array(
        'exposure' => (float)$opt['exposure'],
        'hemi' => (float)$opt['hemi_int'],
        'key' => (float)$opt['key_int'],
        'fill' => (float)$opt['fill_int'],
        'rim' => (float)$opt['rim_int']
      )
    ));

    wp_enqueue_script('oc3dbg-script');
  }

  public function make_module($tag, $handle, $src) {
    if ($handle === 'oc3dbg-script') {
      return '<script type="module" src="' . esc_url($src) . '"></script>';
    }
    return $tag;
  }

  public function inject_canvas() {
    $opt = wp_parse_args(get_option(self::OPT, array()), self::defaults());
    
    // Don't inject if auto-inject is disabled
    if (!$opt['auto_inject']) {
      return;
    }
    
    // Check if should only show on home page
    if ($opt['home_only'] && !is_front_page() && !is_home()) {
      return;
    }
    
    // Add body class to indicate 3D is active
    add_filter('body_class', function($classes) {
      $classes[] = 'oc3d-active';
      return $classes;
    });
    
    echo '<div id="oc3d-wrap"><canvas id="oc3d-canvas"></canvas></div>';
  }

  public function fallback_canvas() {
    if (!did_action('wp_body_open')) {
      $this->inject_canvas();
    }
  }

  public function shortcode() {
    return '<div id="oc3d-wrap"><canvas id="oc3d-canvas"></canvas></div>';
  }
}

new OC3D_Background();