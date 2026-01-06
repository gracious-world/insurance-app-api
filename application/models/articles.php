<?php

/**
 * 文章模型 
 */
defined('IN_PRJ') or die('No permission resources.');

class articles
{
    /**
     * 
     */
    static public function getLists($c_id = '',  $lang = '', $title = '', $recommend = '', $create_time = '', $end_time = '', $start = -1, $amount = DEFAULT_PER_PAGE)
    {

        $sql = "SELECT * FROM `news` WHERE 1  ";
        if ($c_id != '') {
            $sql .= " and c_id='" . $c_id . "' ";
        }
        if ($lang != '') {
            $sql .= " and lang='" . $lang . "' ";
        }
        if ($create_time != '') {
            $sql .= " and create_time >='" . strtotime($create_time) . "' ";
        }
        if ($end_time != '') {
            $sql .= " and create_time <='" . strtotime($end_time) . "' ";
        }

        $sql .= ' ORDER BY create_time  DESC';
        if ($start > -1) {
            $sql .= " LIMIT $start, $amount";
        }

        $data = $GLOBALS['db']->getAll($sql);

        return $data;
    }
    //取得文章分类 带缓存

    static public function getCates()
    {
        $key = 'articlesCate';
        $data = $GLOBALS['redis']->get($key);
        if ($data) {
            return json_decode($data, true);
        }



        $sql = "SELECT * FROM `news_category` where 1  order by  sorts desc ";
        $data  =  $GLOBALS['db']->getAll($sql, 'id');
        $GLOBALS['redis']->set($key, json_encode($data));

        return $data;
    }

    //单个文章 
    static public function getItem($id)
    {
        $sql = "select * from news where 1 ";
        $sql .= " and id='" . $id . "' ";
        return $GLOBALS['db']->getRow($sql);
    }

    //updateItem

    static public function updateItem($id, $data)
    {
        if (!is_numeric($id)) {
            throw new exception('参数无效');
        }

        $tmp = array();
        foreach ($data as $k => $v) {
            $tmp[] = "`$k`='" . $GLOBALS['db']->escape_string($v) . "'";
        }
         $sql = "UPDATE news SET " . implode(',', $tmp) . " WHERE id =$id LIMIT 1";
        if (!$GLOBALS['db']->query($sql)) {
            return FALSE;
        }

        return $GLOBALS['db']->affected_rows();
    }

    //feedback
    static public function feedbacks($username, $start = -1, $amount = DEFAULT_PER_PAGE)
    {
        $sql ="SELECT * FROM feedback where 1";
        if($username!='') {
            $sql .=" and username='".$username."' ";
        }
        $sql .= ' ORDER BY create_time  DESC';
        if ($start > -1) {
            $sql .= " LIMIT $start, $amount";
        }

        $data = $GLOBALS['db']->getAll($sql);

        return $data;
    }
}
