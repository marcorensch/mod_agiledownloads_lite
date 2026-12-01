<?php

namespace Joomla\CMS\Filesystem {
    class Folder
    {
        public static $paths = array();

        public static function listFolderTree($path, $filter, $maxLevel, $level, $parent)
        {
            self::$paths[] = $path;

            return array(
                array('id' => 1, 'parent' => 0, 'name' => 'downloads'),
                array('id' => 2, 'parent' => 0, 'name' => 'administrator'),
            );
        }
    }

    class File
    {
    }
}

namespace Joomla\CMS {
    class Factory
    {
        public static $application;

        public static function getApplication()
        {
            return self::$application;
        }
    }
}

namespace {
    define('_JEXEC', true);

    $sandbox = __DIR__ . '/.get-folders-tree-' . getmypid() . '-' . uniqid();
    $sitePath = $sandbox . '/site';
    $outsidePath = $sandbox . '/outside';
    $neighborPath = $sandbox . '/site-evil';

    mkdir($sitePath . '/downloads', 0777, true);
    mkdir($outsidePath, 0777, true);
    mkdir($neighborPath, 0777, true);
    file_put_contents($sitePath . '/document.txt', 'test');
    symlink($outsidePath, $sitePath . '/link-out');

    define('JPATH_SITE', $sitePath);
    require dirname(__DIR__) . '/helper.php';

    class TestInput
    {
        public $data;

        public function get($name, $default, $filter)
        {
            return $this->data;
        }
    }

    $input = new TestInput();
    \Joomla\CMS\Factory::$application = (object) array('input' => $input);

    function assertSameValue($expected, $actual, $message)
    {
        if ($expected !== $actual) {
            throw new \RuntimeException($message . ': expected ' . var_export($expected, true) . ', got ' . var_export($actual, true));
        }
    }

    function assertRejected($data, $message)
    {
        global $input;

        $input->data = $data;
        $callsBefore = count(\Joomla\CMS\Filesystem\Folder::$paths);
        $result = \ModAgileDownloadsLiteHelper::getFoldersTreeAjax();

        assertSameValue(array(), $result, $message . ' should return an empty array');
        assertSameValue($callsBefore, count(\Joomla\CMS\Filesystem\Folder::$paths), $message . ' should not list a folder');
    }

    function removeTestDirectory($path)
    {
        if (is_link($path) || is_file($path)) {
            unlink($path);
            return;
        }

        if (!is_dir($path)) {
            return;
        }

        foreach (scandir($path) as $entry) {
            if ($entry !== '.' && $entry !== '..') {
                removeTestDirectory($path . DIRECTORY_SEPARATOR . $entry);
            }
        }

        rmdir($path);
    }

    try {
        $input->data = '{"path":""}';
        $result = \ModAgileDownloadsLiteHelper::getFoldersTreeAjax();
        assertSameValue(realpath($sitePath), end(\Joomla\CMS\Filesystem\Folder::$paths), 'empty path should list the site root');
        assertSameValue(array(array('id' => 1, 'parent' => 0, 'name' => 'downloads')), $result, 'existing folder filtering should remain unchanged');

        $input->data = '{"path":"/downloads"}';
        \ModAgileDownloadsLiteHelper::getFoldersTreeAjax();
        assertSameValue(realpath($sitePath . '/downloads'), end(\Joomla\CMS\Filesystem\Folder::$paths), 'valid subfolder should be listed');

        assertRejected('{"path":"/../outside"}', 'parent traversal');

        $input->data = '{"path":"/downloads/../downloads"}';
        \ModAgileDownloadsLiteHelper::getFoldersTreeAjax();
        assertSameValue(realpath($sitePath . '/downloads'), end(\Joomla\CMS\Filesystem\Folder::$paths), 'internal path normalization should be allowed');

        assertRejected('{"path":"/../site-evil"}', 'neighbor path with matching prefix');
        assertRejected('{"path":"/link-out"}', 'symlink outside the site');
        assertRejected('{"path":"/missing"}', 'missing directory');
        assertRejected('{"path":"/document.txt"}', 'file path');
        assertRejected(null, 'missing data');
        assertRejected('{invalid json', 'invalid JSON');
        assertRejected('{"path":null}', 'null path');
        assertRejected('{"path":[]}', 'non-string path');
        assertRejected('{"path":"/bad\u0000path"}', 'NUL byte in path');

        echo "All getFoldersTreeAjax regression tests passed.\n";
    } finally {
        removeTestDirectory($sandbox);
    }
}