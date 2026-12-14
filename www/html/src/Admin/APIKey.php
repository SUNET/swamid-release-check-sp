<?php

namespace releasecheck\Admin;

use PDO;

/**
 * Class collect funtions for admin interface
 */
class APIKey
{
  /**
   * Configuration of application
   */
  protected \releasecheck\Configuration $config;

  /**
   * Setup the class
   *
   * @return void
   */
  public function __construct()
  {
    global $config;
    if (isset($config)) {
      $this->config = $config;
    } else {
      $this->config = new \releasecheck\Configuration();
    }
  }

  /**
   * Return array of apiKeys for a specific user/identifier
   *
   * @param string $identifier
   *
   * @param string $regAuth
   *
   * @return array<mixed>
  */
  public function getApiKeys($identifier, $regAuth = '')
  {
    $sql = 'SELECT *
      FROM `apiKeys`
      WHERE `identifier` = :Identifier';
    $sql .= $regAuth === '' ? '' : ' AND `regAuth`= :RegAuth';
    $keyHandler = $this->config->getDB()->prepare($sql . ' ORDER BY `regAuth`, `expire`;');
    if ($regAuth === '') {
      $keyHandler->execute(['Identifier' => $identifier]);
    } else {
      $keyHandler->execute(['Identifier' => $identifier, 'RegAuth' => $regAuth]);
    }
    return $keyHandler->fetchAll(PDO::FETCH_ASSOC);
  }

  /**
   * Return array of apiKeys for a specific user/identifier
   *
   * @param string $key
   *
   * @return array<mixed>
  */
  public function validateApiKey($key)
  {
    $keyHandler = $this->config->getDB()->prepare('SELECT *
      FROM `apiKeys`
      WHERE `key` = :Key;');
    $keyHandler->execute(['Key' => $key]);
    return $keyHandler->fetchAll(PDO::FETCH_ASSOC);
  }

  /**
   * Adds an API key for a specific user/identifier
   * return key
   *
   * @param string $identifier
   *
   * @param string $regAuth
   *
   * @param string $mail
   *
   * @param int $expire
   *
   * @return string
  */
  public function createApiKey($identifier, $regAuth, $mail = '', $expire = 730)
  {
    $expireDate = time() + $expire * 24 * 60 * 60;
    $key = hash_hmac('sha1', $identifier, strval(join(hrtime())));
    $keyHandler = $this->config->getDB()->prepare('INSERT INTO `apiKeys`
      (`identifier`, `regAuth`, `key`, `mail`, `expire`)
      VALUES (:Identifier, :RegAuth, :Key, :Mail, :Expire);');
    $keyHandler->execute([
      'Identifier' => $identifier,
      'RegAuth' => $regAuth,
      'Key' => $key,
      'Mail' => $mail,
      'Expire' => $expireDate
    ]);
    return $key;
  }

  /**
   * Adds an API key for a specific user/identifier
   * return key
   *
   * @param string $identifier
   *
   * @param string $urlBase
   *
   * @param string $urlTail
   *
   * @return void
   */
  public function showApiKeys($identifier, $urlBase, $urlTail)
  {
    $keys = $this->getApiKeys($identifier);
    printf('          <table class="table table-striped table-bordered">
            <tr><th>Key</th><th>Regauth</th><th>Valid until</th><th></th></tr>%s', "\n");
    foreach ($keys as $key) {
      printf(
        '            <tr>
              <td>%s</td>
              <td>%s</td>
              <td>%s UTC</td>
              <td>%s%d%s</td>
            </tr>%s',
        substr($key['key'], 0, 4) . '....' . substr($key['key'], -4),
        $key['regAuth'],
        date('Y-m-d H:i:s', $key['expire']),
        $urlBase,
        $key['id'],
        $urlTail,
        "\n"
      );
    }
    printf('          </table>%s', "\n");
  }

  /**
   * Remove an API key
   *
   * @param string $identifier
   *
   * @param int $id
   *
   * @return bool
   */
  public function removeApiKey($identifier, $id)
  {
    $keyHandler = $this->config->getDB()->prepare(
      'DELETE FROM `apiKeys`
      WHERE `identifier` = :Identifier AND `id`= :Id;'
    );
    return $keyHandler->execute(['Identifier' => $identifier, 'Id' => $id]);
  }
}
