<?php

defined('IN_PRJ') or die('No permission resources.');

class AdminMenu
{
    public static function getVisibleMenus(): array
    {
        $sql = "SELECT * FROM admin_menu WHERE is_show = 1 ORDER BY parent_id ASC, `order` ASC, id ASC";
        $res = $GLOBALS['db']->getAll($sql);
        if (!is_array($res)) {
            return [];
        }
        return $res;
    }
} 

