<?php
//临时处理程序。 将职位等级和挂钩



$link = mysqli_connect("localhost", 'root', '12344321aa', 'flycp_l11');

$sql ="SELECT * FROM `orders` WHERE 1 GROUP by user_id order by product_id desc ";

$result = mysqli_query($link,$sql);


while($r =mysqli_fetch_assoc($result)) {
    
    $sql ="update caipiao_member set pro_id='".$r['product_id']."' , pro_title='".$r['product_title']."' where id='".$r['user_id']."'  ";
    
    echo $sql.PHP_EOL;
    mysqli_query($link,$sql);
}