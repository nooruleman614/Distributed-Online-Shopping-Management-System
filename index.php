<?php
session_start();

function conn($db){
    return new mysqli("localhost","root","",$db);
}

$nodes = ["Lahore"=>"lahore_db","Karachi"=>"karachi_db","Islamabad"=>"islamabad_db"];

function allOrders($nodes){
    $rows = [];
    foreach($nodes as $city=>$db){
        $con = conn($db);
        $res = $con->query("SELECT * FROM orders");
        while($r = $res->fetch_assoc()){
            $r["node"] = $city;
            $rows[] = $r;
        }
    }
    return $rows;
}

if(isset($_GET["logout"])){
    session_destroy();
    header("Location: index.php");
    exit;
}

$msg = "";
if(isset($_POST["login"])){
    if($_POST["email"]=="admin@gmail.com" && $_POST["password"]=="1234"){
        $_SESSION["user"] = $_POST["email"];
    } else {
        $msg = "<p style='color:red'>Wrong email or password</p>";
    }
}

// PLACE ORDER WITH TRANSACTION
if(isset($_POST["place_order"])){
    $city = $_POST["city"];
    $customer = $_POST["customer"];
    $product = $_POST["product"];
    $qty = (int)$_POST["qty"];

    $con = conn($nodes[$city]);
    $con->begin_transaction();

    try{
        $stmt = $con->prepare("SELECT price, stock FROM products WHERE name=? FOR UPDATE");
        $stmt->bind_param("s",$product);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();

        if(!$row || $row["stock"] < $qty){
            throw new Exception("Stock not available. Transaction rolled back.");
        }

        $amount = $row["price"] * $qty;
        $id = $con->query("SELECT COALESCE(MAX(id),0)+1 AS nid FROM orders")->fetch_assoc()["nid"];

        $stmt = $con->prepare("INSERT INTO orders VALUES (?,?,?,?,CURDATE())");
        $stmt->bind_param("issi",$id,$customer,$product,$amount);
        $stmt->execute();

        $stmt = $con->prepare("UPDATE products SET stock = stock - ? WHERE name=?");
        $stmt->bind_param("is",$qty,$product);
        $stmt->execute();

        $con->commit();
        $_SESSION["msg"] = "Order placed successfully on $city Node. Transaction committed.";
    } catch(Exception $e){
        $con->rollback();
        $_SESSION["msg"] = $e->getMessage();
    }

    header("Location: index.php?page=orders");
    exit;
}

// ROLLBACK DEMO
if(isset($_POST["rollback_demo"])){
    $con = conn("lahore_db");
    $before = $con->query("SELECT COUNT(*) AS c FROM orders")->fetch_assoc()["c"];

    $con->begin_transaction();
    $id = $con->query("SELECT COALESCE(MAX(id),0)+1 AS nid FROM orders")->fetch_assoc()["nid"];
    $con->query("INSERT INTO orders VALUES ($id,'Test User','Laptop',150000,CURDATE())");

    // Simulated failure, so rollback
    $con->rollback();

    $after = $con->query("SELECT COUNT(*) AS c FROM orders")->fetch_assoc()["c"];
    $_SESSION["msg"] = "Rollback Demo: Orders before = $before, after rollback = $after. No data was saved.";
    header("Location: index.php?page=transaction");
    exit;
}
?>
<!DOCTYPE html>
<html>
<head>
<title>Distributed Online Shopping System</title>
<style>
body{font-family:Arial;margin:0;background:#f4f6f9}
.sidebar{position:fixed;left:0;top:0;width:220px;height:100%;background:#0b3d91;color:white;padding:20px}
.sidebar a{display:block;color:white;text-decoration:none;padding:12px 5px;font-size:17px}
.main{margin-left:260px;padding:30px}
.card{background:white;padding:25px;border-radius:8px;box-shadow:0 2px 8px #ccc;margin-bottom:20px}
.boxes{display:flex;gap:20px}
.box{flex:1;background:white;padding:30px;border-radius:8px;text-align:center;box-shadow:0 2px 8px #ccc}
.box h1{color:#0b3d91}
table{width:100%;border-collapse:collapse;background:white}
th{background:#0b3d91;color:white;padding:12px;text-align:left}
td{padding:12px;border-bottom:1px solid #ddd}
.login{width:380px;margin:90px auto;background:white;padding:35px;border-radius:8px;box-shadow:0 2px 12px #bbb;text-align:center}
input,select{width:96%;padding:12px;margin:8px 0;border:1px solid #ccc;border-radius:5px}
button{width:100%;padding:13px;background:#0b3d91;color:white;border:0;border-radius:5px;font-size:16px;cursor:pointer}
.msg{background:#e7f3ff;border:1px solid #0b3d91;padding:15px;border-radius:5px;margin-bottom:20px}
</style>
</head>
<body>

<?php if(!isset($_SESSION["user"])){ ?>

<div class="login">
<h1>Distributed Online<br>Shopping System</h1>
<p>Login to continue</p>
<?php echo $msg; ?>
<form method="post">
<input name="email" placeholder="Email" required>
<input name="password" type="password" placeholder="Password" required>
<button name="login">Login</button>
</form>
<p>Demo: admin@gmail.com / 1234</p>
</div>

<?php } else {
$page = $_GET["page"] ?? "dashboard";
$orders = allOrders($nodes);
$total = 0;
foreach($orders as $o){ $total += $o["amount"]; }
?>

<div class="sidebar">
<h2>Online Shopping</h2>
<a href="index.php?page=dashboard">Dashboard</a>
<a href="index.php?page=products">Products</a>
<a href="index.php?page=placeorder">Place Order</a>
<a href="index.php?page=orders">Orders</a>
<a href="index.php?page=nodes">Nodes</a>
<a href="index.php?page=transaction">Transaction</a>
<a href="index.php?page=reports">Reports</a>
<a href="index.php?logout=1">Logout</a>
</div>

<div class="main">

<?php if(isset($_SESSION["msg"])){ ?>
<div class="msg"><?php echo $_SESSION["msg"]; unset($_SESSION["msg"]); ?></div>
<?php } ?>

<?php if($page=="dashboard"){ ?>
<h1>Dashboard</h1>
<div class="boxes">
<div class="box"><h3>Total Products</h3><h1>5</h1></div>
<div class="box"><h3>Total Orders</h3><h1><?php echo count($orders); ?></h1></div>
<div class="box"><h3>Total Sales</h3><h1>Rs. <?php echo $total; ?></h1></div>
</div>
<br>
<div class="card"><h3>System Nodes</h3>
<p>Lahore Node, Karachi Node and Islamabad Node are connected.</p></div>

<?php } elseif($page=="products"){ ?>
<h1>Products</h1>
<table>
<tr><th>ID</th><th>Product</th><th>Price</th><th>Stock</th></tr>
<?php
$con = conn("lahore_db");
$res = $con->query("SELECT * FROM products");
while($r = $res->fetch_assoc()){
    echo "<tr><td>{$r['id']}</td><td>{$r['name']}</td><td>Rs. {$r['price']}</td><td>{$r['stock']}</td></tr>";
}
?>
</table>

<?php } elseif($page=="placeorder"){ ?>
<h1>Place Order</h1>
<div class="card">
<form method="post">
<label>Customer Name</label>
<input name="customer" placeholder="Customer Name" required>
<label>Select City (Node)</label>
<select name="city">
<option>Lahore</option>
<option>Karachi</option>
<option>Islamabad</option>
</select>
<label>Select Product</label>
<select name="product">
<option>Laptop</option>
<option>Mobile Phone</option>
<option>Headphones</option>
<option>Smart Watch</option>
<option>Keyboard</option>
</select>
<label>Quantity</label>
<input name="qty" type="number" value="1" min="1" required>
<button name="place_order">Place Order</button>
</form>
<p>If stock is not available, the transaction will be rolled back automatically.</p>
</div>

<?php } elseif($page=="orders"){ ?>
<h1>Orders</h1>
<p>Distributed Query: data from Lahore, Karachi and Islamabad nodes.</p>
<table>
<tr><th>Node</th><th>Order ID</th><th>Customer</th><th>Product</th><th>Amount</th><th>Date</th></tr>
<?php foreach($orders as $o){
    echo "<tr><td>{$o['node']}</td><td>{$o['id']}</td><td>{$o['customer']}</td><td>{$o['product']}</td><td>Rs. {$o['amount']}</td><td>{$o['order_date']}</td></tr>";
} ?>
</table>

<?php } elseif($page=="nodes"){ ?>
<h1>Distributed Nodes</h1>
<?php foreach($nodes as $city=>$db){
    $con = conn($db);
    $p = $con->query("SELECT COUNT(*) AS c FROM products")->fetch_assoc()["c"];
    $o = $con->query("SELECT COUNT(*) AS c FROM orders")->fetch_assoc()["c"];
    echo "<div class='card'><h3>$city Node</h3><p>Database: $db</p><p>Products: $p (Replicated)</p><p>Orders: $o (Fragmented)</p><p>Status: Online</p></div>";
} ?>

<?php } elseif($page=="transaction"){ ?>
<h1>Transaction and Rollback</h1>
<div class="card">
<h3>How Transaction Works</h3>
<p>1. Transaction starts with BEGIN.</p>
<p>2. Stock is checked and locked.</p>
<p>3. Order is inserted and stock is reduced.</p>
<p>4. If everything is correct, COMMIT saves the data.</p>
<p>5. If any error occurs, ROLLBACK cancels all changes.</p>
</div>
<div class="card">
<h3>Rollback Demo</h3>
<p>Click the button. A test order will be inserted and then rolled back, so no data will be saved.</p>
<form method="post">
<button name="rollback_demo">Run Rollback Demo</button>
</form>
</div>
<div class="card">
<h3>Try Rollback Yourself</h3>
<p>Go to Place Order and order Laptop with quantity 100. Stock is less than 100, so the order will fail and rollback will happen automatically.</p>
</div>

<?php } elseif($page=="reports"){ ?>
<h1>Reports</h1>
<div class="card">
<p><b>Total Products:</b> 5</p>
<p><b>Total Orders:</b> <?php echo count($orders); ?></p>
<p><b>Total Sales:</b> Rs. <?php echo $total; ?></p>
<p><b>Total Nodes:</b> 3</p>
<p><b>Fragmentation:</b> Orders divided by city</p>
<p><b>Replication:</b> Products table copied on all nodes</p>
<p><b>Transaction:</b> Commit on success, Rollback on failure</p>
</div>
<?php } ?>

</div>
<?php } ?>

</body>
</html>