<?php
final class Notify {
  static function push(int $uid, string $type, string $title, ?string $body = null, ?string $link = null): void {
    Db::exec('INSERT INTO notifications(user_id,type,title,body,link) VALUES(?,?,?,?,?)', [$uid, $type, $title, $body, $link]);
    Realtime::emit('notification', ['title' => $title, 'link' => $link], [$uid], false);
    Push::queue($uid, $title, $body, $link);   // push ke HP/PC yang berlangganan (dikirim setelah request selesai)
  }
}
