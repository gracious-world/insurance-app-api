<?php
//临时处理程序。 标记 保费是否要扣一半 


$link = mysqli_connect("localhost", 'root', '12344321aa', 'flycp_l11');

//  date("Y-m-d 00:00:00") 
$str =    date("Y-m-d 00:00:00") ; 
$sql = "select * from caipiao_fuddetail where type=13 and create_time >='" .  $str . "' order by id asc ";
// echo $sql.PHP_EOL;

$result = mysqli_query($link, $sql);

while ($r = mysqli_fetch_assoc($result)) {
    $lists[$r['id']] = $r;
}

// print_r($lists); die();


$tmp = [];
$endTime = '';
$records = [];

$a = '';
// echo count($lists); die("FFFF");

foreach ($lists as $k => $v) {
    //
    // print_r($v);
    //先确定时间 
    $tmp = getTwo($v);
    if (isset($tmp['id'])) {
        //有第二条
        $endTime = $tmp['create_time'];
    }

    $a = getInfo($v,$endTime);;
    if (!empty($a)) {

        $records[$v['id']] = $a;
    }
}


// print_r($records); die();
//对记录处理 
foreach ($records as $k => $v) {//644

    // print_r($v);
    foreach ($v as $k2 => $v2) { //172 
         $betCount = count($v2);
        echo "KEY:".$k2." 注数：".$betCount.PHP_EOL;

        if($betCount < 5){
            echo "不够 5注  ".$k2.PHP_EOL;
            echo '账变单ID '.$k;
            echo PHP_EOL; 
            $sql = "UPDATE caipiao_fuddetail SET  have_need_return='1' WHERE  id='".$k."'";
            echo "SQL: ".$sql.PHP_EOL;

            $res = mysqli_query($link, $sql);
            if ($res === false) {
                echo "SQL执行失败: ".mysqli_error($link).PHP_EOL;
            } else {
                echo "SQL执行成功: affected_rows=".mysqli_affected_rows($link).PHP_EOL;
                // 更新后再次取值，确认是否真正写入
                $checkSql = "select have_need_return from caipiao_fuddetail where id='".$k."' limit 1";
                $checkRes = mysqli_query($link, $checkSql);
                $checkRow = $checkRes ? mysqli_fetch_assoc($checkRes) : null;
                $after = $checkRow && isset($checkRow['have_need_return']) ? $checkRow['have_need_return'] : 'null';
                echo "更新后 have_need_return=".$after.PHP_EOL;
            }
        }
    }
 
}


function getTwo($one)
{


    global $link;

    $sql = " select * from caipiao_fuddetail where 1 and uid=".$one['uid']." and type=13 and create_time >'" . $one['create_time'] . "' and id!=" . $one['id'] . " order by id asc  ";
// echo $sql.PHP_EOL;
    $result = mysqli_query($link, $sql);

    return mysqli_fetch_assoc($result);
}


function getInfo($v,$endTime ='')
{
    global $link; 

    $sql = "select * from casino_gamerecord where 1 and username='" . $v['username'] . "'  and bet_time >='" . $v['create_time'] . "'  ";
    if ($endTime != '') {
        $sql .= " and bet_time <='" . $endTime . "' ";
    }
    $sql .= " order by bet_time ASC";

    // echo $sql.PHP_EOL;
    $s = mysqli_query($link, $sql);
    $i = 1;
    while ($tt = mysqli_fetch_assoc($s)) {

        $records[$v['uid']][$i] = $tt;

        $i++;
    }


    return $records;
}
 
