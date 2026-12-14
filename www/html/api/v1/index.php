<?php

# Script to dump IdP:s info for import in other tools

require_once '../../vendor/autoload.php';
$config = new \releasecheck\Configuration();

$admin = $config->getExtendedClass('Admin', '');
$apiKey = $config->getExtendedClass('Admin\APIKeys', '');
$testSuite = $config->getExtendedClass('TestSuite', '');

$headers = apache_request_headers();
if (! isset($headers['Authorization'])) {
  http_response_code(400);
  echo json_encode(["message" => "incomplete authorization header"]);
  exit;
}

if (!preg_match("/^Bearer\s+(.*)$/", $headers['Authorization'], $matches)) {
  http_response_code(400);
  echo json_encode(["message" => "incomplete authorization header"]);
  exit;
}

$token = substr($headers['Authorization'], 7);
if (! $keyInfo = $apiKey->validateApiKey($token)) {
  http_response_code(401);
  echo json_encode(["message" => "invalid API key"]);
  exit;
}

$sql = sprintf(
  "SELECT `idps`.`entityID`, `tests`.`time`, `tests`.`test`, `tests`.`testResult`
  FROM `idps`, `testRuns`, `tests`
  WHERE `idps`.`id` = `testRuns`.`idp_id`
    AND `testRuns`.`id` = `tests`.`testRun_id`
    AND `test` IN ('%s','mfa')
    %s
    ORDER BY `idps`.`entityID`, `tests`.`test`, `tests`.`time`  DESC;",
  implode("','", $testSuite->getECTests()),
  $keyInfo[0]['regAuth'] == '*' ? '' : " AND `idps`.`registrationAuthority` = :RegAuth"
);

$sqlesi = sprintf(
  "SELECT `idps`.`entityID`, `tests`.`time`, `tests`.`test`, `tests`.`testResult`
  FROM `idps`, `testRuns`, `tests`
  WHERE `idps`.`id` = `testRuns`.`idp_id`
    AND `testRuns`.`id` = `tests`.`testRun_id`
    AND (`test` = 'esi'
      OR `test` = 'esi-stud')
    %s
  ORDER BY `idps`.`entityID`, `tests`.`test` DESC, `tests`.`time`  DESC;",
  $keyInfo[0]['regAuth'] == '*' ? '' : " AND `idps`.`registrationAuthority` = :RegAuth"
);

$testHandler = $config->getDb()->prepare($sql);
$testESIHandler = $config->getDb()->prepare($sqlesi);
if ($keyInfo[0]['regAuth'] != '*') {
  $testHandler->bindValue('RegAuth', $keyInfo[0]['regAuth']);
  $testESIHandler->bindValue('RegAuth', $keyInfo[0]['regAuth']);
}

$metaObj = new \stdClass();

$oldIdP = '';
$oldTest = '';
$entityArray = [];
$testHandler->execute();
while ($testResult = $testHandler->fetch(PDO::FETCH_ASSOC)) {
  if ($oldIdP == $testResult['entityID'] && $oldTest == $testResult['test']) {
    # Skip older results
    continue;
  }
  $partObj = new \stdClass();
  $partObj->entityID = $testResult['entityID'];
  $partObj->test = $testResult['test'];
  $partObj->time = $testResult['time'];
  $partObj->result = $testResult['testResult'];
  $entityArray[] = $partObj;
  unset($partObj);
  $oldIdP = $testResult['entityID'];
  $oldTest = $testResult['test'];
}

$testESIHandler->execute();
$oldIdP = '';
$oldTest = '';
$ESITestResult = '';
while ($testResult = $testESIHandler->fetch(PDO::FETCH_ASSOC)) {
  if ($oldIdP == $testResult['entityID'] && $oldTest == $testResult['test']) {
    # Skip older results
    continue;
  }
  $ESITime = '';
  if ($testResult['test'] == 'esi') {
    if ($ESITestResult == '' || $ESITestResult <> 'schacPersonalUniqueCode OK') {
      $ESITime = $testResult['time'];
      $ESITestResult = $testResult['testResult'];
    }
    $partObj = new \stdClass();
    $partObj->entityID = $testResult['entityID'];
    $partObj->test = 'esi';
    $partObj->time = $ESITime;
    $partObj->result = $ESITestResult;
    $entityArray[] = $partObj;
    unset($partObj);
    $ESITestResult = '';
  } else {
    $ESITime = $testResult['time'];
    $ESITestResult = $testResult['testResult'];
  }
  $oldIdP = $testResult['entityID'];
  $oldTest = $testResult['test'];
}

$Obj = new \stdClass();
$Obj->meta = $metaObj;
$Obj->objects = $entityArray;

header('Content-type: application/json');
print json_encode($Obj);
