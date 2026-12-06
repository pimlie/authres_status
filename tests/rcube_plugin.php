<?php

// The expected image paths in the tests are the pre-1.7 ones (no static.php/ prefix).
if (!defined('RCUBE_VERSION')) {
    define('RCUBE_VERSION', '1.6.0');
}

if (!defined('RCUBE_INSTALL_PATH')) {
    define('RCUBE_INSTALL_PATH', __DIR__ . '/../vendor/roundcube/roundcubemail/');
}

// used by Roundcube's html class
define('RCUBE_CHARSET', 'UTF-8');

class rcube_plugin
{

    public $urlbase = 'plugins/authres_status/';
    public $home = __DIR__ . '/..';
    public $hooks = [];
    public $includes = [];
    public $api;

    public function __construct()
    {
        // like the json output, without asset_url()
        $this->api = (object) ['output' => new stdClass()];
    }

    public function add_texts($dir)
    {
    }

    public function load_config()
    {
    }

    public function add_hook($hook, $callback)
    {
        $this->hooks[] = $hook;
    }

    public function include_stylesheet($fn)
    {
        $this->includes[] = $fn;
    }

    public function include_script($fn)
    {
        $this->includes[] = $fn;
    }

    public function local_skin_path()
    {
        return 'skins/elastic';
    }

    public function gettext($p)
    {
        global $labels;
    
        if (!isset($labels)) {
            include __DIR__ . "/../localization/en_US.inc";
        }

        return $labels[$p];
    }
}
