<?php

const HTML_NO_RUN = 'no run';
const HTML_SPACE10 =  '          ';

//Load composer's autoloader
require_once '../html/vendor/autoload.php';
$fedList = [];
$fullAdmin = false;
$extraContent = '';
require_once './fedlist.php';
$config = new \releasecheck\Configuration();

$federation = $config->getFederation();

$html = $config->getExtendedClass('HTML');
$admin = $config->getExtendedClass('Admin', '');
$apiKey = $config->getExtendedClass('Admin\APIKey', '');
$collapseIcons = array();

$tab = isset($_GET['tab']) ? $_GET['tab'] : '';

$queryStr = '';
foreach (['tab', 'idp', 'id'] as $param) {
  $queryStr .= isset($_GET[$param]) ? sprintf('%s=%s&', $param, urlencode($_GET[$param])) : '';
}
$queryStrShow = (isset($_GET['show']) && $_GET['show'] == 'all') ? '&show=all' : '';

$extraContent = sprintf(
  '%s            <li role="presentation" class="nav-item dropdown">
              <a class="nav-link dropdown-toggle" data-toggle="dropdown" href="#" role="button" aria-haspopup="true"' .
      ' aria-expanded="false">
              %s
              <div class="dropdown-menu">
                <a class="dropdown-item" href=".?tab=apiKey%s">%s</a>%s',
  "\n",
  _('Settings'),
  $queryStrShow,
  _('API Keys'),
  "\n"
);

if (isset($_SERVER['saml_entitlement'])) {
  $showAll = false;
  foreach (explode(';', $_SERVER['saml_entitlement']) as $entitlement) {
    switch ($entitlement) {
      case 'urn:geant:eduteams.org:service:eduteams:group:eduGAIN:eduGAIN-OT#eduteams.org':
      case 'urn:geant:eduteams.org:service:eduteams:group:eduGAIN:eduGAIN-Support#eduteams.org':
      case 'urn:geant:eduteams.org:service:eduteams:group:eduGAIN:release-check-admin#eduteams.org':
        if (isset($_GET['show']) && $_GET['show'] == 'all') {
          $admin->setFullAdmin();
          $showAll = true;
        } else {
        }
        $fullAdmin = true;
        break;
      default:
        if (substr($entitlement, 0, 66) == 'urn:geant:eduteams.org:service:eduteams:group:eduGAIN:Federations:') {
          # Strip #eduteams.org from end
          # And get SWAMID from SWAMID:Delegates
          $fedparts = explode(':', substr($entitlement, 66, -13));
          /* array is loaded from fedlist.php
          @phpstan-ignoreisset.offset */
          if (isset($fedList[$fedparts[0]])) {
            $admin->addRegAuth($fedList[$fedparts[0]]);
          }
        }
    }
  }
  if ($fullAdmin) {
    $extraContent .= sprintf(
      '                <a class="dropdown-item" href=".?%sshow=%s">%s</a>%s',
      $queryStr,
      $showAll ? 'reg' : 'all',
      $showAll ? _('Show your registered registrationAuthorities') : _('Show all registrationAuthorities'),
      "\n"
    );
  }
}
$extraContent .= sprintf(
  '                <a class="dropdown-item" href=".?tab=profile%s">%s</a>
              </div>
            </li>',
  $queryStrShow,
  _('Profile')
);

$html->showHTMLHead();
$html->showContentHeader($queryStr, $extraContent);

if (! isset($_SERVER['Shib-Identity-Provider'])) {
  printf(
    '<h1>' . _('Not logged in') . '</h1>
  Please <a href="https://admin.%s/Shibboleth.sso/%s?entityID=https://proxy.eduteams.org/proxy">Login</a>',
    $config->basename(),
    $federation['LoginURL'],
  );
  $html->showContentFooter();
  $html->showScripts();
  exit;
}

printf('      <div class="row">
        <div class="col">%s', "\n");
$admin->showNavTabs($tab);
printf(
  '        </div>
      </div>%s',
  "\n"
);
if ($tab != '') {
  if (isset($admin->getTests()[$tab])) {
    $admin->showTab($tab);
  } else {
    switch ($tab) {
      case 'mfa':
        $admin->showMFA();
        break;
      case 'esi':
        $admin->showESI();
        break;
      case 'AllTests':
        if (isset($_GET['idp']) && $admin->haveAccess2Idp($_GET['idp'])) {
          $displayName = isset($_SERVER['Meta-displayName']) ? $_SERVER['Meta-displayName'] : '';
          $display = new \releasecheck\Display();
          $testrun = $display->getTestruns($_GET['idp'], 'AllTests', true);
          printf(
            '        <h3>' . _('Result for') . ' %s (%s)%s</h3>%s',
            $displayName,
            htmlspecialchars($_GET['idp']),
            $testrun['time'] == HTML_NO_RUN ? '' : ' (' . $testrun['time'] . ')',
            "\n"
          );
          $display->showResultsECTests($_GET['idp'], $testrun, false);
        }
        break;
      case 'profile':
        printf('      <div class="row">
        <div class="col">
          <h3>' . _('Your profile') . '</h3>
          ' . _('This is what we got from eduTEAMS') . ':
          <table class="table table-striped table-bordered">%s', "\n");
        foreach ($_SERVER as $key => $value) {
          if (substr($key, 0, 5) == 'saml_') {
            $value = str_replace(";", "<br>", $value);
            printf('            <tr><td>%s</td><td>%s</td></tr>%s', substr($key, 5), $value, "\n");
          }
        }
        printf('          </table>%s        </div>%s      </div>%s', "\n", "\n", "\n");
        break;
      case 'apiKey':
        printf('      <div class="row">
        <div class="col">
          <h3>' . _('API Keys') . '</h3>%s', "\n");
        if (isset($_GET['removeKey']) && isset($_SERVER['saml_subject-id']) && isset($_GET['id'])) {
          $apiKey->removeApiKey($_SERVER['saml_subject-id'], $_GET['id']);
          print HTML_SPACE10 . _('Key removed') . ".<hr>\n";
        }
        if (isset($_GET['addKey']) && isset($_SERVER['saml_subject-id']) && isset($_SERVER['saml_mail'])) {
          if (isset($_GET['regAuth'])) {
            if (isset($admin->getRegAuth()[$_GET['regAuth']]) || ($fullAdmin && $_GET['regAuth'] == '*')) {
              if (sizeof($apiKey->getApiKeys($_SERVER['saml_subject-id'], $_GET['regAuth'])) > 2) {
                printf(HTML_SPACE10 . _('You already have %d keys registered.') . ' ' . _('Please remove one.'), 3);
              } else {
                $code = $apiKey->createApiKey($_SERVER['saml_subject-id'], $_GET['regAuth'], $_SERVER['saml_mail']);
                printf(
                  HTML_SPACE10 . _('API Key created.') . '<br>' . _('Please write this down.') .
                  '<b><pre>%s</pre></b>%s',
                  $code,
                  "\n"
                );
              }
            } else {
              printf(
                HTML_SPACE10 . _("You doesn't have access to") . ' %s%s',
                htmlspecialchars($_GET['regAuth']),
                "\n"
              );
            }
          } else {
            print "          " . _('Missing regAuth') . "\n";
          }
          print "          <hr>\n";
        }
        if (isset($_SERVER['saml_subject-id']) && isset($_SERVER['saml_mail'])) {
          $removeBase = sprintf('<a href=".?tab=apiKey%s&removeKey&id=', $queryStrShow);
          $removeTail = '"><button type="button" class="btn btn-danger">Remove</button></a>';
          $apiKey->showApiKeys($_SERVER['saml_subject-id'], $removeBase, $removeTail);
          printf('          %s%s', _('Add API Key for'), "\n");
          foreach ($admin->getRegAuth() as $regAuth) {
            printf(
              '          <a href=".?tab=apiKey%s&addKey&regAuth=%s">' .
              '<button type="button" class="btn btn-success">%s</button></a>%s',
              $queryStrShow,
              urlencode($regAuth),
              $regAuth,
              "\n"
            );
          }
          if ($fullAdmin) {
            printf(
              '          <a href=".?tab=apiKey%s&addKey&regAuth=*">' .
              '<button type="button" class="btn btn-success">all regAuths</button></a>%s',
              $queryStrShow,
              "\n"
            );
          }
        } else {
          printf(
            '          %s.<br>%s <a href=".?tab=profile%s">%s</a>%s',
            _('Missing subject-id and/or mail'),
            _('Please check'),
            $queryStrShow,
            _('Profile'),
            "\n"
          );
        }
        printf('        </div>%s      </div>%s', "\n", "\n");
        break;
      default:
    }
  }
  $html->addTableSort('resultTable');
} else {
  if (sizeof($admin->getRegAuth()) > 0) {
    printf('      <div class="row">
        <div class="col">
          ' . _('You are registered for the following registrationAuthority') . ':
          <ul>%s', "\n");
    foreach ($admin->getRegAuth() as $regAuth) {
      printf('            <li>%s</li>%s', $regAuth, "\n");
    }
    printf('          </ul>%s', "\n");
    printf('        </div>
      </div>%s', "\n");
  } else {
    printf('      <div class="row">
        <div class="col">
          ' . _('You are NOT registered for any registrationAuthorities') . '
        </div>
      </div>%s', "\n");
  }
}


$html->showContentFooter();
$html->showScripts($collapseIcons);
