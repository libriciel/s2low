<?php

namespace S2lowLegacy\Model;

use S2lowLegacy\Lib\SQL;
use S2lowLegacy\Lib\SQLQuery;

class MessageAdminSQL extends SQL
{
    private $cachePath;

    public function __construct(
        SQLQuery $sqlQuery,
        $cachePath,
    ) {
        parent::__construct($sqlQuery);
        $this->cachePath = $cachePath;
    }

    private function getMessageFromInfo($message_info)
    {
        $message = new MessageAdmin($this->cachePath);
        if ($message_info) {
            $message->message_id = $message_info['id'];
            $message->niveau = $message_info['niveau'];
            $message->message = $message_info['message'];
            $message->date_publication = $message_info['date_publication'];
            $message->date_retrait = $message_info['date_retrait'];
            $message->user_id = $message_info['user_id'];
            $message->is_publie = $message_info['is_publie'];
            $message->is_retire = $message_info['is_retire'];
            $message->titre = $message_info['titre'];
            $message->user_id_publieur = $message_info['user_id_publieur'];
            $message->user_id_retireur = $message_info['user_id_retireur'];
        }
        return $message;
    }

    public function getPublishedMessage()
    {
        $sql = "SELECT * FROM message_admin WHERE is_publie=true AND is_retire=false";
        return $this->getMessageFromInfo($this->queryOne($sql));
    }

    public function getMessages()
    {
        $sql = "SELECT * FROM message_admin WHERE is_publie=true AND is_retire=false";
        return $this->queryOne($sql);
    }
}
