<?php

namespace S2lowLegacy\Model;

use HTMLPurifier;
use HTMLPurifier_Config;
use Parsedown;

class MessageAdmin
{
    private const DEFAULT_CACHE_PATH = "/var/run/htmlpurifier";

    public $message_id;
    public $titre;
    public $niveau = 0;
    public $message;
    public $date_publication;
    public $date_retrait;
    public $user_id;
    public $user_id_publieur;
    public $user_id_retireur;
    public $is_publie;
    public $is_retire;

    public $cachePath;

    public function __construct(
        $cachePath = self::DEFAULT_CACHE_PATH
    ) {
        $this->cachePath = $cachePath;
    }

    public function getMessage()
    {
        $parsedown = new Parsedown();
        $result = $parsedown->parse($this->message);
        $purifyconfig = HTMLPurifier_Config::createDefault();

        $purifyconfig->set('Cache.SerializerPath', $this->cachePath);
        $HTMLPurifier = new HTMLPurifier($purifyconfig);
        $result = $HTMLPurifier->purify($result);
        return $result;
    }

    private function getNiveauCSS()
    {
        $niveau = [0 => 'info',1 => 'info','warning','danger'];
        return $niveau[$this->niveau];
    }

    public function displayMessage()
    {
        ?>
        <br/><br/>
        <div class="alert alert-<?php echo $this->getNiveauCSS() ?> message-admin">
            <h2><span class="glyphicon glyphicon-exclamation-sign" aria-hidden="true"></span>&nbsp;&nbsp;
            <?php hecho($this->titre) ?></h2>
                <?php echo $this->getMessage() ?>
            <br/><br/>
        </div>
        <br/><br/>
        <?php
    }

    public function displayTitre()
    {
        if (! $this->titre) {
            return;
        }
        ?>
        <p>
            <a class="label label-<?php echo $this->getNiveauCSS() ?>" href="/"><?php hecho($this->titre) ?></a>
        </p>
        <?php
    }
}
