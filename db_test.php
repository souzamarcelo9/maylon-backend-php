<?php
$conn = mysqli_connect("localhost", "dkfxzw8fcnru_vertexfs", "kz~90vRnCsSX", "dkfxzw8fcnru_smartmobility_db");

if (!$conn) {
    die("Connection failed: " . mysqli_connect_error());
}
echo "Connected successfully! The user and DB names are correct.";
?>