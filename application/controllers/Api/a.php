<?php

$link = mysqli_connect("localhost",'root','12344321aa','flycp_l11');

// $sql ="select * from orders where status =1 and created_at >'2026-03-15 01:37:00'";


// $result =mysqli_query($link,$sql);

// $d=[];
// while($r = mysqli_fetch_array($result)) {
    
//     $sql ="insert into  order_change_history(order_id,user_id,username,created_at,info,type)VALUES('".$r['id']."', '".$r['user_id']."','".$r['username']."','".$r['created_at']."','首次确认订单','frist' )";
    
//     echo $sql.PHP_EOL;
//     mysqli_query($link,$sql);
    
// }
  $sql ="select * from orders where status =1 and created_at >'2026-03-15 01:37:00'";


$result =mysqli_query($link,$sql);

$d=[];
while($r = mysqli_fetch_array($result)) {
    
    $sql =" update  caipiao_fuddetail set order_id='".$r['id']."' ,product_id='".$r['product_id']."'  where uid='".$r['user_id']."' and type='13'  ";
        echo $sql.PHP_EOL;
    mysqli_query($link,$sql);

}