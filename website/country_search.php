<?php

$active = basename($_SERVER['PHP_SELF']);
include 'checkuser.php';
include 'topstuff.php'; 

// get the list of continents
$sql_continents = "SELECT DISTINCT continent 
                   FROM country
                   ORDER BY continent";

$stmt = $pdo->prepare($sql_continents);
$stmt->execute();
$continents = $stmt->fetchAll(PDO::FETCH_NUM);


// get the list of badges
$sql_badges = "SELECT name 
                   FROM badges
                   ORDER BY badge_id";

$stmt = $pdo->prepare($sql_badges);
$stmt->execute();
$badges = $stmt->fetchAll(PDO::FETCH_NUM);


// when form is submitted, either searchstring or continent should be present in the _GET array
$searchstring = $_GET['searchstring'];
$continent = $_GET['continent'];

// show results even when no filters are applied

$sql = "
SELECT c.code, c.name, c.population, c.head_of_state, ci.name as city_name, 
string_agg(cb.points::text, ',' ORDER BY cb.badge_id) AS badgepoints
FROM country c LEFT JOIN city ci on c.capital = ci.id
LEFT JOIN countrybadges cb ON c.code = cb.country_code
WHERE C.name ILIKE :pattern";

$params = ['pattern' => "%".$searchstring."%"];

// if continent is present, add it to the where clause and the list of parameters
if (!empty($continent)){
    $sql = $sql." AND C.continent = :continent ";

    $params['continent'] = $continent;
}

$sql = $sql." GROUP BY c.code, c.name, c.population, c.head_of_state, ci.name 
ORDER BY c.name";  

try {
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $countries = $stmt->fetchAll(PDO::FETCH_NUM);
}
catch (PDOException $e) {
    dumpSqlForDebugging($pdo, $sql, $params);
    echo "<p>Error: " . $e->getMessage();
}    
?>
<div class="mainpage">
    <form method="get" action="country_search.php">
        <label for="searchstring">Country name</label>
        <input type="text" name="searchstring" 
               value="<?php echo htmlspecialchars($searchstring); ?>">
        <label for="continent">Continent</label>       
        <select name="continent">
            <option></option> -- Add an empty option
        <?php
        
         foreach($continents as $c){
            echo '<option value="'.$c[0].'"';
            if ($c[0] == $continent) {
                echo ' selected ';}
            echo '>'.$c[0].'</option>';
        }     
        ?>
        </select>
        <input type="submit" value="Search">
    </form>
<?php

if (!empty($countries)) {   
    echo "<table>";
    echo "<tr>
        <th>Name</th><th>Population</th>
        <th>Head of State</th><th>Capital City</th>";
    foreach ($badges as $b) {
        echo "<th>".$b[0]."</th>";
    }
    echo "</tr>";

    foreach ($countries as $row){ 
        echo '<tr>';
        echo '<td><a href="add-country.php?code='.$row[0].'">'.$row[1].'</a></td>';
        for ($i = 2; $i < 5; $i++) {
    	     echo '<td>'.$row[$i].'</td>';
        }
        $row[5] = explode(',', $row[5]); // turns the comma-delimited list back into an array
        foreach ($row[5] as $points) {
           echo '<td>'.($points==0 ? '' : $points).'</td>';
        }   
        echo '</tr>';
    }
    echo "</table>";    
}    
   
?> 
</div>    
</body>
</html>
