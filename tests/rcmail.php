<?php

// rcmail, also used as its config, storage and output
class rcmail
{
    public static $prefs = [];
    public static $search_set;
    public static $env = [];

    private static $instance;

    public $task = 'mail';
    public $config;
    public $storage;
    public $output;

    public function __construct()
    {
        $this->config = $this->storage = $this->output = $this;
    }

    public static function get_instance()
    {
        if (!self::$instance) {
            self::$instance = new self();
        }

        return self::$instance;
    }

    public function get($name, $def = null)
    {
        return self::$prefs[$name] ?? $def;
    }

    public function get_search_set()
    {
        return self::$search_set;
    }

    public function set_env($name, $value)
    {
        self::$env[$name] = $value;
    }

    public function get_charset()
    {
        return 'UTF-8';
    }

    public static function Q($str, $mode = 'strict', $newlines = true)
    {
        return rcube_utils::rep_specialchars_output($str, 'html', $mode, $newlines);
    }
}

class_alias('rcmail', 'rcube'); // used by rcube_utils
