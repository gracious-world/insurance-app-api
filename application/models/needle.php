<?php

/**
 *  插针
 */
defined('IN_PRJ') or die('No permission resources.');

class needle
{
    static public function getLists($symbol = '',  $base = '', $target = '',  $created_at = '', $end_time = '', $start = -1, $amount = DEFAULT_PER_PAGE)
    {

        $sql = "SELECT * FROM `needle` WHERE 1  ";
        if ($symbol != '') {
            $sql .= " and symbol='" . $symbol . "' ";
        }
        if ($base != '') {
            $sql .= " and base='" . $base . "' ";
        }

        if ($created_at != '') {
            $sql .= " and created_at >='" . $created_at . "' ";
        }
        if ($end_time != '') {
            $sql .= " and created_at <='" . $end_time . "' ";
        }
        if ($target != '') {
            $sql .= " and target  ='" . $target . "' ";
        }

        $sql .= ' ORDER BY created_at  DESC';
        if ($start > -1) {
            $sql .= " LIMIT $start, $amount";
        }
 
        $data = $GLOBALS['db']->getAll($sql);

        return $data;
    }


    


    static public function getCountLists($symbol = '',  $base = '', $target = '',  $created_at = '', $end_time = '')
    {

        $sql = "SELECT COUNT(*) as counts FROM `needle` WHERE 1  ";
        if ($symbol != '') {
            $sql .= " and symbol='" . $symbol . "' ";
        }
        if ($base != '') {
            $sql .= " and base='" . $base . "' ";
        }

        if ($created_at != '') {
            $sql .= " and created_at >='" . $created_at . "' ";
        }
        if ($end_time != '') {
            $sql .= " and created_at <='" . $end_time . "' ";
        }
        if ($target != '') {
            $sql .= " and target  ='" . $target . "' ";
        }
 
        $data = $GLOBALS['db']->getRow($sql);

        return $data;
    }

    static public function deleteItem($id)
    {
        if(is_numeric($id) && $id>0) {
            $sql = "DELETE FROM needle  WHERE id =" . intval($id);
            return $GLOBALS['db']->query($sql);
        } else {
            return false;
        }
    }
}
