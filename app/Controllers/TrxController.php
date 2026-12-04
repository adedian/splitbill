<?php
final class TrxController {
  const LOCK_SQL = "EXISTS(SELECT 1 FROM debt_period_transactions pt JOIN debt_periods d ON d.id=pt.period_id WHERE pt.trx_id=t.id AND d.status IN ('menunggu_penyelesaian','sebagian_selesai','lunas'))";

  static function canSee(array $u, int $id): bool {
    return Auth::isAdmin($u) || (bool)Db::val('SELECT 1 FROM transaction_participants WHERE trx_id=? AND user_id=?', [$id, $u['id']]);
  }

  static function list(array $p, array $in): array {
    $u = Auth::need(); $w = ['t.deleted_at IS NULL']; $a = [];
    if (!Auth::isAdmin($u)) { $w[] = 'EXISTS(SELECT 1 FROM transaction_participants tp WHERE tp.trx_id=t.id AND tp.user_id=?)'; $a[] = $u['id']; }
    $st = $_GET['status'] ?? ''; if (in_array($st, ['draft', 'final', 'void'], true)) { $w[] = 't.status=?'; $a[] = $st; } else $w[] = "t.status<>'void'";
    if (!empty($_GET['from'])) { $w[] = 't.trx_date>=?'; $a[] = $_GET['from']; }
    if (!empty($_GET['to'])) { $w[] = 't.trx_date<=?'; $a[] = $_GET['to']; }
    if (!empty($_GET['q'])) { $w[] = 't.place LIKE ?'; $a[] = '%' . $_GET['q'] . '%'; }
    if (!empty($_GET['user'])) { $w[] = 'EXISTS(SELECT 1 FROM transaction_participants x WHERE x.trx_id=t.id AND x.user_id=?)'; $a[] = (int)$_GET['user']; }
    $lim = min(100, max(1, (int)($_GET['limit'] ?? 50))); $off = max(0, (int)($_GET['offset'] ?? 0));
    $rows = Db::all('SELECT t.id,t.trx_date,t.place,t.capital_user_id,t.status,t.version,t.created_by,p.total_price,p.total_paid,p.factor,' . self::LOCK_SQL . ' AS locked,
      (SELECT GROUP_CONCAT(DISTINCT i.user_id) FROM transaction_items i WHERE i.trx_id=t.id) AS users
      FROM transactions t JOIN transaction_payments p ON p.trx_id=t.id WHERE ' . implode(' AND ', $w) . " ORDER BY t.trx_date DESC,t.id DESC LIMIT $lim OFFSET $off", $a);
    foreach ($rows as &$r) { $r['users'] = $r['users'] ? array_map('intval', explode(',', $r['users'])) : []; $r['locked'] = (bool)$r['locked']; }
    return $rows;
  }

  static function show(array $p, array $in): array { return self::detail((int)$p['id'], Auth::need()); }

  static function detail(int $id, array $u): array {
    if (!self::canSee($u, $id)) throw new HttpError(404, 'Transaksi tidak ditemukan');
    $t = Db::one('SELECT t.*,p.total_price,p.total_paid,p.factor,' . self::LOCK_SQL . ' AS locked FROM transactions t JOIN transaction_payments p ON p.trx_id=t.id WHERE t.id=? AND t.deleted_at IS NULL', [$id]);
    if (!$t) throw new HttpError(404, 'Transaksi tidak ditemukan');
    $t['locked'] = (bool)$t['locked'];
    $items = Db::all('SELECT i.id,i.user_id,i.menu,i.qty,i.unit_price,i.line_price,a.adjusted FROM transaction_items i LEFT JOIN transaction_allocations a ON a.item_id=i.id WHERE i.trx_id=? ORDER BY i.sort,i.id', [$id]);
    $shares = Db::all('SELECT i.user_id,SUM(i.line_price) line,SUM(a.adjusted) adjusted FROM transaction_items i LEFT JOIN transaction_allocations a ON a.item_id=i.id WHERE i.trx_id=? GROUP BY i.user_id', [$id]);
    foreach ($shares as &$s) $s['adjusted_r'] = $s['adjusted'] === null ? null : Money::r((string)$s['adjusted']);
    $per = Db::all("SELECT d.id,d.name,d.status FROM debt_period_transactions pt JOIN debt_periods d ON d.id=pt.period_id WHERE pt.trx_id=? AND d.status<>'dibatalkan'", [$id]);
    return ['trx' => $t, 'items' => $items, 'shares' => $shares, 'periods' => $per];
  }

  private static function validate(array $in, array $u, ?array $old): array {
    $dt = DateTime::createFromFormat('Y-m-d', (string)($in['date'] ?? ''));
    if (!$dt || $dt->format('Y-m-d') !== $in['date']) throw new ValidationError('Tanggal tidak valid', ['date' => 'tidak valid']);
    $place = trim((string)($in['place'] ?? '')); if ($place === '' || mb_strlen($place) > 150) throw new ValidationError('Nama restoran wajib (maks 150 huruf)', ['place' => 'wajib']);
    $cap = (int)($in['capital_user_id'] ?? 0);
    $paid = Money::num($in['total_paid'] ?? null, 'total_paid', 2, true);
    $raw = $in['items'] ?? []; if (!is_array($raw) || !$raw) throw new ValidationError('Minimal satu pesanan', ['items' => 'kosong']);
    if (count($raw) > 300) throw new ValidationError('Terlalu banyak baris', ['items' => 'max 300']);
    $items = [];
    foreach ($raw as $k => $r) {
      $m = trim((string)($r['menu'] ?? '')); if ($m === '' || mb_strlen($m) > 150) throw new ValidationError('Nama menu baris ' . ($k + 1) . ' wajib', ['items' => 'menu']);
      $qty = Money::num($r['qty'] ?? null, 'qty'); if (bccomp($qty, '0', 2) <= 0 || bccomp($qty, '99999', 2) > 0) throw new ValidationError('Jumlah baris ' . ($k + 1) . ' tidak valid', ['items' => 'qty']);
      $unit = Money::num($r['unit_price'] ?? null, 'harga'); $line = bcmul($qty, $unit, 2);
      $items[] = ['user_id' => (int)($r['user_id'] ?? 0), 'menu' => $m, 'qty' => $qty, 'unit' => $unit, 'line' => $line];
    }
    $ids = array_values(array_unique(array_merge(array_column($items, 'user_id'), [$cap])));
    $okRows = Db::all('SELECT id,is_active FROM users WHERE id IN(' . Db::in($ids) . ')', $ids);
    if (count($okRows) !== count($ids)) throw new ValidationError('Ada pengguna yang tidak dikenal', ['items' => 'user']);
    $oldIds = $old ? array_map('intval', array_column(Db::all('SELECT user_id FROM transaction_participants WHERE trx_id=?', [$old['id']]), 'user_id')) : [];
    foreach ($okRows as $r) if (!$r['is_active'] && !in_array((int)$r['id'], $oldIds, true)) throw new ValidationError('Pengguna nonaktif tidak dapat ditambahkan', ['items' => 'user']);
    if (!Auth::isAdmin($u) && !in_array((int)$u['id'], $ids, true)) throw new HttpError(403, 'Anda hanya dapat mencatat transaksi yang melibatkan diri sendiri');
    return ['date' => $in['date'], 'place' => $place, 'cap' => $cap, 'note' => trim((string)($in['note'] ?? '')) ?: null, 'paid' => $paid, 'items' => $items];
  }

  static function save(array $p, array $in): array {
    $u = Auth::need(); $id = isset($p['id']) ? (int)$p['id'] : null;
    $old = $id ? Db::one('SELECT * FROM transactions WHERE id=? AND deleted_at IS NULL', [$id]) : null;
    if ($id && !$old) throw new HttpError(404, 'Transaksi tidak ditemukan');
    $d = self::validate($in, $u, $old);
    $receipt = Http::image('receipt', 'receipts');
    try {
      $id = Db::tx(function () use ($u, $id, $d, $in, $receipt) {
        $oldIds = [];
        if ($id) {
          $t = Db::one('SELECT * FROM transactions WHERE id=? AND deleted_at IS NULL FOR UPDATE', [$id]);
          if (!Auth::isAdmin($u) && (int)$t['created_by'] !== (int)$u['id']) throw new HttpError(403, 'Hanya pembuat atau admin yang dapat mengubah transaksi');
          if ($t['status'] === 'void') throw new HttpError(409, 'Transaksi sudah dibatalkan');
          if (PeriodService::isLocked($id)) throw new HttpError(409, 'Transaksi terkunci oleh totalan terkonfirmasi. Batalkan totalan lebih dulu.');
          if ((int)($in['version'] ?? 0) !== (int)$t['version']) throw new HttpError(409, 'Data sudah diubah pengguna lain. Muat ulang lalu coba lagi.', ['conflict' => true]);
          $oldIds = array_map('intval', array_column(Db::all('SELECT user_id FROM transaction_participants WHERE trx_id=?', [$id]), 'user_id'));
          $rc = $receipt ?: (!empty($in['remove_receipt']) ? null : $t['receipt_img']);
          Db::exec('UPDATE transactions SET trx_date=?,place=?,capital_user_id=?,note=?,receipt_img=?,status=?,version=version+1 WHERE id=?',
            [$d['date'], $d['place'], $d['cap'], $d['note'], $rc, $d['paid'] === null ? 'draft' : 'final', $id]);
          Db::exec('DELETE FROM transaction_allocations WHERE trx_id=?', [$id]);
          Db::exec('DELETE FROM transaction_items WHERE trx_id=?', [$id]);
          Db::exec('DELETE FROM transaction_participants WHERE trx_id=?', [$id]);
        } else {
          $id = Db::insert('INSERT INTO transactions(trx_date,place,capital_user_id,note,receipt_img,status,created_by) VALUES(?,?,?,?,?,?,?)',
            [$d['date'], $d['place'], $d['cap'], $d['note'], $receipt, $d['paid'] === null ? 'draft' : 'final', $u['id']]);
        }
        $keys = []; $n = 0;
        foreach ($d['items'] as $i) {
          $iid = Db::insert('INSERT INTO transaction_items(trx_id,user_id,menu,qty,unit_price,line_price,sort) VALUES(?,?,?,?,?,?,?)', [$id, $i['user_id'], $i['menu'], $i['qty'], $i['unit'], $i['line'], $n++]);
          $keys[] = ['key' => $iid, 'user_id' => $i['user_id'], 'line' => $i['line']];
        }
        $c = AllocationService::calc($keys, $d['paid']);
        Db::exec('REPLACE INTO transaction_payments(trx_id,total_price,total_paid,factor) VALUES(?,?,?,?)', [$id, $c['total_price'], $c['total_paid'], $c['factor']]);
        Db::exec('REPLACE INTO transaction_capital(trx_id,user_id,amount) VALUES(?,?,?)', [$id, $d['cap'], $c['total_paid']]);
        foreach ($keys as $k) if ($c['final']) Db::exec('INSERT INTO transaction_allocations(item_id,trx_id,user_id,adjusted) VALUES(?,?,?,?)', [$k['key'], $id, $k['user_id'], $c['alloc'][$k['key']]]);
        $part = array_unique(array_merge(array_column($d['items'], 'user_id'), [$d['cap'], (int)$u['id']]));
        foreach ($part as $pid) Db::exec('INSERT INTO transaction_participants(trx_id,user_id) VALUES(?,?)', [$id, $pid]);
        Audit::log($oldIds ? 'trx.update' : 'trx.create', 'transaction', $id, ['place' => $d['place'], 'paid' => $c['total_paid'], 'factor' => $c['factor']]);
        Realtime::emit('trx', ['id' => $id], array_merge($part, $oldIds));
        foreach (array_diff($part, $oldIds, [(int)$u['id']]) as $pid) Notify::push((int)$pid, 'trx', 'Transaksi baru: ' . $d['place'], 'Anda dilibatkan oleh ' . $u['name'], "#/trx/$id");
        return $id;
      });
    } catch (Throwable $e) { if ($receipt) @unlink(ROOT . '/storage/uploads/receipts/' . $receipt); throw $e; }
    return self::detail($id, $u);
  }

  static function void(array $p, array $in): array {
    $u = Auth::need(); $id = (int)$p['id'];
    Db::tx(function () use ($u, $id) {
      $t = Db::one('SELECT * FROM transactions WHERE id=? AND deleted_at IS NULL FOR UPDATE', [$id]);
      if (!$t || !self::canSee($u, $id)) throw new HttpError(404, 'Transaksi tidak ditemukan');
      if (!Auth::isAdmin($u) && (int)$t['created_by'] !== (int)$u['id']) throw new HttpError(403, 'Hanya pembuat atau admin');
      if (PeriodService::isLocked($id)) throw new HttpError(409, 'Transaksi terkunci oleh totalan terkonfirmasi');
      if ($t['status'] === 'void') throw new HttpError(409, 'Sudah dibatalkan');
      Db::exec("UPDATE transactions SET status='void',version=version+1 WHERE id=?", [$id]);
      Audit::log('trx.void', 'transaction', $id, ['place' => $t['place']]);
      Realtime::emit('trx', ['id' => $id], array_column(Db::all('SELECT user_id FROM transaction_participants WHERE trx_id=?', [$id]), 'user_id'));
    });
    return self::detail($id, $u);
  }
}
