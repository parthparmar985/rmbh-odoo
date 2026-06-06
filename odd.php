<!DOCTYPE html>
<html>
<head>
    <title>Odd Even Checker</title>
</head>
<body>

    <h2>Odd Even Number Checker</h2>

    <form method="post">
        Enter a Number:
        <input type="number" name="number" required>
        <input type="submit" value="Check">
    </form>

    <?php
    if ($_SERVER["REQUEST_METHOD"] == "POST") {

        $number = $_POST['number'];

        if ($number % 2 == 0) {
            echo "<h3>$number is Even Number</h3>";
        } else {
            echo "<h3>$number is Odd Number</h3>";
        }
    }
    ?>

</body>
</html>