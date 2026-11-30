<?php
$active = basename($_SERVER['PHP_SELF']);
include 'checkuser.php';
include 'topstuff.php'; 
?>
<div class="mainpage">
<?php

// get the list of continents
$sql_continents = "SELECT DISTINCT continent 
                   FROM country
                   ORDER BY continent";

$stmt = $pdo->prepare($sql_continents);
$stmt->execute();
$continents = $stmt->fetchAll(PDO::FETCH_NUM);

// get the list of badges
$sql_badges = "SELECT * 
                   FROM badges
                   ORDER BY badge_id";

$stmt = $pdo->prepare($sql_badges);
$stmt->execute();
$badges = $stmt->fetchAll(PDO::FETCH_ASSOC);

if($_SESSION["accesslvl"] == 1 && isset($_POST['submit_visit'])) { // the visit form has been submitted, so process the data
    try {
        $pdo->beginTransaction();
        $visitSql = "INSERT INTO visit (user_id, country_code, visit_date, reflection, photo)
             VALUES (:user_id, :country_code, :visit_date, :reflection, :photo)";
        $visitStmt = $pdo->prepare($visitSql);

        $photoData = null;
        if (isset($_FILES['photo']) && $_FILES['photo']['error'] === UPLOAD_ERR_OK) {
            $photoData = file_get_contents($_FILES['photo']['tmp_name']);
        } // uploaded files are stored in a temporary location on the server, 
        // and PHP provides the path to that file in $_FILES['photo']['tmp_name']

        $visitStmt->bindValue(':user_id', $_SESSION['user_id']);
        $visitStmt->bindValue(':country_code', $_POST['code']);
        $visitStmt->bindValue(':visit_date', $_POST['visit_date']);
        $visitStmt->bindValue(':reflection', $_POST['reflection']);

        if ($photoData === null) {
            $visitStmt->bindValue(':photo', null, PDO::PARAM_NULL);
        } else {
            $visitStmt->bindValue(':photo', $photoData, PDO::PARAM_LOB);
        }

        $visitStmt->execute();   // no array here: passing one would override the bindings
        $pdo->commit();
        echo '<p>Visit recorded successfully!</p>';
        $_GET["code"] = $_POST["code"]; // set the country code for displaying the visit form again
    } catch (PDOException $e) {
        $pdo->rollBack();
        echo "<p>Failed to record visit: " . htmlspecialchars($e->getMessage()) . "</p>";
    }
}

if ($_GET['submit_main']=="yes") { // the main form has been submitted, so process the data
try {
    // 1. Start the transaction
    $pdo->beginTransaction();

    if($_GET["mode"] == "add"){
       
      // 2. Insert the country record into the country table

      // a) make a list of all fields
      $fields = ['code', 'name', 'local_name', 'continent', 'region',
            'government_form', 'population', 'indep_year'];

      // b) keep only fields that actually have a value
      $countryparam = array_filter(
          array_intersect_key($_GET, array_flip($fields)),
          fn($v) => $v !== ''
      );

      $cols = array_keys($countryparam);
      $countrysql  = 'INSERT INTO country (' . implode(', ', $cols) . ') VALUES (:' . implode(', :', $cols) . ')';

      $stmt = $pdo->prepare($countrysql);
      $stmt->execute($countryparam);

      // 3. Insert the badge records into the countrybadges table

      foreach ($badges as $b) {
          $badge_id = $b["badge_id"];
          // note $_GET["badge_values"][$badge_id] ?? 0 only works when it is not set at all, not when it is left empty
          $points = !empty($_GET["badge_values"][$badge_id]) ? $_GET["badge_values"][$badge_id] : 0;
          $updateBadgeSql = "INSERT INTO countrybadges (country_code, badge_id, points) 
                             VALUES (:country_code, :badge_id, :points)";
          $updateBadgeStmt = $pdo->prepare($updateBadgeSql);
          $updateBadgeStmt->execute([
                  'country_code' => $_GET["code"],
                  'badge_id' => $badge_id,
                  'points' => $points,
              ]);
          }

    }
    else {
      // 2. Update the country record in the country table
      $countrysql = "UPDATE country SET name = :name, 
                     local_name = :local_name, 
                     continent = :continent, 
                     region = :region, 
                     government_form = :government_form, 
                     population = :population, 
                     indep_year = :indep_year WHERE code = :code";
      $countryparam = [
          'code' => $_GET["code"],
          'name' => $_GET["name"],
          'local_name' => $_GET["local_name"] ?? null,
          'continent' => $_GET["continent"],
          'region' => $_GET["region"],
          'government_form' => $_GET["government_form"],
          'population' => $_GET["population"],
          'indep_year' => $_GET["indep_year"] ?? null,
      ];

      // Uncomment the line below if your query fails and you want to test it in SQL:
      //dumpSqlForDebugging($pdo, $countrysql, $countryparam);
      $stmt = $pdo->prepare($countrysql);
      $stmt->execute($countryparam);

      // 3. Update the badge records in the countrybadges table
      foreach ($badges as $b) {
          $badge_id = $b["badge_id"];
          // note $_GET["badge_values"][$badge_id] ?? 0 only works when it is not set at all, not when it is left empty
          $points = !empty($_GET["badge_values"][$badge_id]) ? $_GET["badge_values"][$badge_id] : 0;
          $updateBadgeSql = "UPDATE countrybadges SET points = :points 
                             WHERE country_code = :country_code AND badge_id = :badge_id";
          $updateBadgeStmt = $pdo->prepare($updateBadgeSql);
          $badgeparam = [
              'country_code' => $_GET["code"],
              'badge_id' => $badge_id,
              'points' => $points,
          ];
          //dumpSqlForDebugging($pdo, $updateBadgeSql, $badgeparam);
          $updateBadgeStmt->execute($badgeparam);
      }

      // 4. Delete existing countrylanguage records for this country      
      $deleteChildSql = "DELETE FROM world.countrylanguage 
                         WHERE country_code = :country_code";
      $deleteChildStmt = $pdo->prepare($deleteChildSql);
      $deleteChildStmt->execute(['country_code' => $_GET["code"]]);


    }

    // 4. Insert the countrylanguage records into the countrylanguage table
  
    $childSql = "INSERT INTO world.countrylanguage (country_code, language, is_official, percentage) 
                    VALUES (:country_code, :language, :is_official, :percentage)";
    $childStmt = $pdo->prepare($childSql);
    // iterate over the elements of the arrays holding child info
    for ($i = 0; $i < count($_GET["language"]); $i++) {
            // Skip completely blank rows if the user left extra form inputs empty
            if (!empty($_GET["language"][$i])){
              $params = [
                  'country_code' => $_GET["code"],
                  'language'   => $_GET["language"][$i] ?? null,
                  'is_official'   => $_GET["is_official"][$i] ?? 'false',
                  'percentage'    => $_GET["percentage"][$i] ?? null,
              ];
              //dumpSqlForDebugging($pdo, $childSql, $params);
              $childStmt->execute($params);
            }
    }

    // 5. Everything worked! Save all changes permanently.
    $pdo->commit();
    echo '<p>Success! Redirecting to home page...</p>';
    echo '<meta http-equiv="refresh" content="3;url=country_search.php">';

} catch (PDOException $e) {
    // 5. Something broke! Undo everything.
    $pdo->rollBack();
    echo "<p>Failure!</p>";

    // Show the exact database error
    echo "<p>Database Error: " . htmlspecialchars($e->getMessage())."</p>";
}
}
else { // the main form has not been submitted, so display the form
  if($_GET["mode"] != "add" && isset($_GET["code"])) { // we are in edit mode, so get the existing data for the country
    // get the country data for the form
    $sql = "SELECT * FROM country WHERE code = :code";
    $stmt = $pdo->prepare($sql);
    $stmt->execute(['code' => $_GET["code"]]);
    $countrydata = $stmt->fetch(PDO::FETCH_ASSOC);

    // get the countrylanguage data for the form
    $sql = "SELECT * FROM countrylanguage WHERE country_code = :country_code";
    $stmt = $pdo->prepare($sql);
    $stmt->execute(['country_code' => $_GET["code"]]);
    $languagedata = $stmt->fetchAll(PDO::FETCH_ASSOC);

    // get the badge points data for the form
    $sql = "SELECT * FROM countrybadges WHERE country_code = :country_code ORDER BY badge_id";
    $stmt = $pdo->prepare($sql);
    $stmt->execute(['country_code' => $_GET["code"]]);
    $badgedata = $stmt->fetchAll(PDO::FETCH_ASSOC);
  }
?>
    <form action="add-country.php" method="get" <?php if($_SESSION["accesslvl"] != 2) { echo 'inert'; } ?>
      >
      <!-- save the mode in a hidden input field so we know whether to add or edit
      another option would be to hide the information in the value of the submit button, but that would be less clear-->
        <input type="hidden" name="mode" value="<?php echo htmlspecialchars($_GET["mode"]); ?>">
        <label for="code">Country code</label>
        <input type="text" id="code" name="code" required minlength="3" maxlength="3"
               pattern="[A-Za-z]{3}" placeholder="e.g. NLD" 
               value="<?php echo htmlspecialchars($countrydata['code'] ?? ''); ?>">
 
        <label for="name">Name</label>
        <input type="text" id="name" name="name" 
        value="<?php echo htmlspecialchars($countrydata['name'] ?? ''); ?>" required maxlength="52">

        <label for="local_name">Local name (optional) </label>
        <input type="text" id="local_name" name="local_name" 
        value = "<?php echo htmlspecialchars($countrydata['local_name'] ?? ''); ?>"
        maxlength="45">

        <label for="continent">Continent</label>
        <select id="continent" name="continent" required>
         <option value=""></option>
         <?php
        
         foreach($continents as $c){
            echo '<option value="'.$c[0].'"';
            if ($c[0] == $countrydata['continent'] ?? '') {
                echo ' selected ';}
            echo '>'.$c[0].'</option>';
         }     
         ?>
        </select>

        <label for="region">Region</label>
        <input type="text" id="region" 
        value="<?php echo htmlspecialchars($countrydata['region'] ?? ''); ?>" 
        name="region" required maxlength="26">

        <label for="government_form">Government form</label>
        <input type="text" id="government_form"
         value="<?php echo htmlspecialchars($countrydata['government_form'] ?? ''); ?>"
         name="government_form" required maxlength="45">

        <label for="population">Population</label>
        <input type="number" id="population" name="population" required
               value="<?php echo htmlspecialchars($countrydata['population'] ?? '0'); ?>" 
               min="0" max="10000000000" step="1" value="0">

        <label for="indep_year">Independence year (optional)</label>
        <input type="number" id="indep_year" name="indep_year" 
        value="<?php echo htmlspecialchars($countrydata['indep_year'] ?? ''); ?>"
               min="-32768" max="32767" step="1">

      <fieldset>
        <legend>Languages spoken</legend>
        <table>
            <tr>
              <th>Language</th>
              <th>Official</th>
              <th>Percentage of population</th>
            </tr>
            <?php
            if (!empty($languagedata)) {
                foreach ($languagedata as $lang) {
                    echo '<tr>';
                    echo '<td><input type="text" name="language[]" maxlength="30" value="'.htmlspecialchars($lang['language']).'"></td>';
                    echo '<td><input type="checkbox" name="is_official[]" value="true" '.($lang['is_official'] ? 'checked' : '').'></td>';
                    echo '<td><input type="number" name="percentage[]" min="0" max="100" step="0.1" value="'.htmlspecialchars($lang['percentage']).'"></td>';
                    echo '</tr>';
                }
            }
            
            for ($i = 0; $i < 3; $i++) {
              echo '<tr>';
              echo '<td><input type="text" name="language[]" maxlength="30"></td>';
              echo '<td><input type="checkbox" name="is_official[]" value="true"></td>';
              echo '<td><input type="number" name="percentage[]" min="0" max="100" step="0.1"></td>';
              echo '</tr>';
            }
            ?>
        </table>
      </fieldset>
      <fieldset>
        <legend>Badges</legend>
        <table>
            <tr>
        <?php
        for($i = 0; $i < count($badges); $i++) {
            $b = $badges[$i];
            echo '<td>'.$b["name"].'</td>';
            echo '<td><input type="number" name="badge_values['.$b["badge_id"].']" 
                                        min="0" max="100" step="1"';
            if (isset($badgedata[$i]) && $badgedata[$i]["badge_id"] == $b["badge_id"] ) {
               echo 'value="'.$badgedata[$i]["points"].'"';
            }  
            echo '></td>'; 
            
        }
        ?>
            </tr>
        </table>
      </fieldset>
      <?php
      if($_SESSION["accesslvl"] == 2) {
        echo '<button type="submit" name="submit_main" value="yes">Submit</button>';
      }
      ?>
    </form>
<?php
} // end of main form not submitted
if($_SESSION["accesslvl"] == 1) {
    $sql_visit = "SELECT * FROM visit WHERE user_id = :user_id AND country_code = :country_code";
    $stmt = $pdo->prepare($sql_visit);
    $stmt->execute(['user_id' => $_SESSION["user_id"], 'country_code' => $_GET["code"]]);
    $visitdata = $stmt->fetch(PDO::FETCH_ASSOC);
    if ($visitdata) {
        echo '<table><tr><th>Visit date</th><th>Notes</th><th>Photo</th></tr>';
        echo '<tr><td>'.htmlspecialchars($visitdata['visit_date']).'</td>';
        echo '<td>'.htmlspecialchars($visitdata['reflection']).'</td>';

        $photo = $visitdata['photo'];
        if (is_resource($photo)) {
            $photo = stream_get_contents($photo);
        }

        if (!empty($photo)) {
            echo '<td><img src="data:image/jpeg;base64,'.base64_encode($photo).'" alt="Visit Photo"></td>';
        } else {
            echo '<td></td>';
        }
        echo '</tr></table>';
    }
    else {
        echo '<form action="add-country.php" method="post" enctype="multipart/form-data">';
        echo '<input type="hidden" name="code" value="'.htmlspecialchars($_GET["code"]).'">';
        echo '<table><tr><th>Visit date</th><th>Notes</th><th>Photo</th><th>Submit</th></tr>';
        echo '<tr><td><input type="date" name="visit_date" value="'.date("Y-m-d").'"></td>';
        echo '<td><textarea name="reflection" maxlength="1000"></textarea></td>';
        echo '<td><input type="file" name="photo" accept="image/*"></td>';
        echo '<td><input type="submit" name="submit_visit" value="Record Visit"></td></tr></table>';
        echo '</form>';
    }
}   
?>
  </div>
</body>
</html>

