<?php

namespace App\Services;

use App\Exceptions\BizException;
use App\Models\ChatMember;
use App\Models\ChatMessage;
use App\Models\ChatRoom;
use App\Models\User;
use App\Support\Tenant;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** Obrolan antar pengguna satu perusahaan: berdua atau grup. */
class ChatService
{
    /** Pengguna aktif di perusahaan ini, selain diri sendiri. */
    public static function people(): Collection
    {
        return User::where('is_active', true)->whereKeyNot(auth()->id())->whereHas('companies', fn ($q) => $q->where('companies.id', Tenant::id()))->orderBy('name')->get(['id', 'name']);
    }

    public static function member(int $roomId, ?int $userId = null): ChatMember
    {
        // Ruang milik perusahaan lain tidak ikut terbaca karena ChatRoom tersaring.
        return ChatMember::whereHas('room')->where('chat_room_id', $roomId)->where('user_id', $userId ?? auth()->id())->firstOrFail();
    }

    public static function rooms(): Collection
    {
        $me = auth()->id();

        return ChatRoom::with(['members.user:id,name'])->whereHas('members', fn ($q) => $q->where('user_id', $me))->orderByDesc('last_at')->limit(200)->get()->each(function (ChatRoom $r) use ($me) {
            $mine = $r->members->firstWhere('user_id', $me);
            $r->setAttribute('judul', static::title($r));
            $r->setAttribute('baru', ChatMessage::where('chat_room_id', $r->id)->where('id', '>', $mine->read_id)->where('user_id', '!=', $me)->whereNull('removed_at')->count());
            $r->setAttribute('akhir', ChatMessage::where('chat_room_id', $r->id)->latest('id')->first());
        });
    }

    public static function title(ChatRoom $r): string
    {
        return $r->kind === 'pribadi' ? (string) ($r->members->firstWhere('user_id', '!=', auth()->id())?->user?->name ?? 'Pengguna') : (string) $r->name;
    }

    public static function unread(): int
    {
        $me = auth()->id();

        return Tenant::id() && $me ? (int) DB::table('chat_messages as m')->join('chat_members as a', 'a.chat_room_id', '=', 'm.chat_room_id')->where('m.company_id', Tenant::id())->where('a.user_id', $me)
            ->whereColumn('m.id', '>', 'a.read_id')->where('m.user_id', '!=', $me)->whereNull('m.removed_at')->count() : 0;
    }

    /** Obrolan berdua: selalu ruang yang sama untuk pasangan yang sama. */
    public static function direct(int $userId): ChatRoom
    {
        if (! static::people()->contains('id', $userId)) {
            throw new BizException('Pengguna itu tidak ada di perusahaan ini.');
        }
        $pair = collect([(int) auth()->id(), $userId])->sort()->implode('-');

        return DB::transaction(function () use ($pair, $userId) {
            $room = ChatRoom::firstOrCreate(['pair_key' => $pair], ['kind' => 'pribadi', 'user_id' => auth()->id(), 'last_at' => now()]);
            foreach ([auth()->id(), $userId] as $id) {
                $room->members()->firstOrCreate(['user_id' => $id]);
            }

            return $room;
        });
    }

    public static function group(string $name, array $userIds): ChatRoom
    {
        $ids = static::people()->whereIn('id', array_map('intval', $userIds))->pluck('id');
        if (trim($name) === '' || $ids->isEmpty()) {
            throw new BizException('Isi nama grup dan pilih minimal satu anggota.');
        }

        return DB::transaction(function () use ($name, $ids) {
            $room = ChatRoom::create(['kind' => 'grup', 'name' => mb_substr(trim($name), 0, 100), 'user_id' => auth()->id(), 'last_at' => now()]);
            foreach ($ids->push(auth()->id()) as $id) {
                $room->members()->create(['user_id' => $id]);
            }

            return $room;
        });
    }

    /** Ubah anggota grup. Hanya pembuatnya yang boleh. */
    public static function setMembers(ChatRoom $room, array $userIds): void
    {
        if ($room->kind !== 'grup' || (int) $room->user_id !== (int) auth()->id()) {
            throw new BizException('Hanya pembuat grup yang bisa mengubah anggotanya.');
        }
        $ids = static::people()->whereIn('id', array_map('intval', $userIds))->pluck('id')->push((int) auth()->id());
        $latest = (int) $room->messages()->max('id');
        DB::transaction(function () use ($room, $ids, $latest) {
            $room->members()->whereNotIn('user_id', $ids)->delete();
            $ids->each(fn ($id) => $room->members()->firstOrCreate(['user_id' => $id], ['read_id' => $latest]));
        });
    }

    public static function leave(ChatRoom $room): void
    {
        if ($room->kind !== 'grup') {
            throw new BizException('Obrolan berdua tidak bisa ditinggalkan.');
        }
        static::member($room->id)->delete();
    }

    public static function send(int $roomId, ?string $body, ?string $file = null, ?string $fileName = null): ChatMessage
    {
        $member = static::member($roomId);
        $body = trim((string) $body);
        if ($body === '' && ! $file) {
            throw new BizException('Pesan masih kosong.');
        }
        $message = ChatMessage::create(['chat_room_id' => $roomId, 'user_id' => auth()->id(), 'body' => mb_substr($body, 0, 5000) ?: null, 'file' => $file, 'file_name' => $fileName]);
        $message->room->update(['last_at' => now()]);
        $member->update(['read_id' => $message->id]);

        return $message;
    }

    public static function remove(int $messageId): void
    {
        ChatMessage::where('user_id', auth()->id())->findOrFail($messageId)->update(['removed_at' => now(), 'body' => null]);
    }

    public static function read(int $roomId): void
    {
        $last = (int) ChatMessage::where('chat_room_id', $roomId)->max('id');
        $m = static::member($roomId);
        $m->read_id < $last && $m->update(['read_id' => $last]);
    }
}
