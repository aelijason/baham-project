<?php

namespace App\Modules\Notifications;

use App\Models\User;
use App\Modules\Discovery\ProfileSearchIndex;
use App\Modules\Discovery\SyntheticSearchAccess;
use App\Modules\Profiles\Models\MemberProfileDetails;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

final class NotificationQuery
{
    public function counts(Builder $base): array
    {
        return [
            'total' => (clone $base)->whereNull('n.archived_at')->count(),
            'unread' => (clone $base)->whereNull('n.archived_at')->whereNull('n.read_at')->count(),
            'required' => $this->actionRequired(clone $base)->whereNull('n.archived_at')->count(),
            'recent' => (clone $base)->whereNull('n.archived_at')->where('n.created_at', '>=', now()->subDays(7))->count(),
            'archived' => (clone $base)->whereNotNull('n.archived_at')->count(),
            'interactions' => (clone $base)->whereNull('n.archived_at')->where('n.category', 'interactions')->count(),
            'membership' => (clone $base)->whereNull('n.archived_at')->where('n.category', 'membership')->count(),
            'account' => (clone $base)->whereNull('n.archived_at')->where('n.category', 'account')->count(),
        ];
    }

    public function for(User $user): Builder
    {
        $query = DB::table('member_notifications as n')->where('n.recipient_id', $user->id)->whereNull('n.dismissed_at');
        $details = MemberProfileDetails::query()->where('user_id', $user->id)->first();
        $allowed = [];
        foreach (NotificationCatalog::EVENTS as $event => $definition) {
            if (! $definition[2] || ! in_array(data_get($details?->data, 'notifications.'.$definition[2]), [false, 0, '0'], true)) {
                $allowed[] = $event;
            }
        }
        $query->whereIn('n.event', $allowed);

        // The search index may still exist after an actor becomes ineligible or
        // its source profile changes. Resolve that boundary before counting or
        // paginating so hidden rows cannot leave ghost badges or empty pages.
        $eligibleActorIds = [];
        $actors = User::query()->whereIn('id', function (Builder $actors) use ($user): void {
            $actors->select('actor_id')->distinct()->from('member_notifications')
                ->where('recipient_id', $user->id)->whereNotNull('actor_id');
        })->cursor();
        foreach ($actors as $actor) {
            if (! app(SyntheticSearchAccess::class)->candidateAllowed($user, $actor)) {
                continue;
            }
            $index = DB::table('profile_search_index')->where('user_id', $actor->id)->first();
            if ($index && app(ProfileSearchIndex::class)->isCurrent($actor, $index)) {
                $eligibleActorIds[] = $actor->id;
            }
        }
        $query->where(function (Builder $query) use ($eligibleActorIds): void {
            $query->whereNull('n.actor_id')->orWhereIn('n.actor_id', $eligibleActorIds);
        });

        // Related activity is visible only while its source and actor are still eligible.
        $query->where(function (Builder $query): void {
            $query->whereNull('n.actor_id')->orWhere(function (Builder $query): void {
                $query->whereNotExists(function (Builder $blocks): void {
                    $blocks->selectRaw('1')->from('member_blocks as b')->where(function (Builder $pair): void {
                        $pair->whereColumn('b.blocker_id', 'n.recipient_id')->whereColumn('b.blocked_id', 'n.actor_id')
                            ->orWhere(function (Builder $reverse): void {
                                $reverse->whereColumn('b.blocked_id', 'n.recipient_id')->whereColumn('b.blocker_id', 'n.actor_id');
                            });
                    });
                })->whereExists(function (Builder $index): void {
                    $index->selectRaw('1')->from('profile_search_index as psi')->whereColumn('psi.user_id', 'n.actor_id');
                });
            });
        });
        $query->where(function (Builder $query): void {
            $query->whereNull('n.source_type')
                ->orWhere(function (Builder $source): void {
                    $source->where('n.source_type', 'interest')->whereExists(function (Builder $row): void {
                        $row->selectRaw('1')->from('member_interest_requests as i')->whereColumn('i.id', 'n.source_id')->where(function (Builder $pair): void {
                            $pair->where(function (Builder $received): void {
                                $received->where('n.event', 'interest_received')->whereColumn('i.recipient_id', 'n.recipient_id')->whereColumn('i.sender_id', 'n.actor_id');
                            })->orWhere(function (Builder $accepted): void {
                                $accepted->where('n.event', 'interest_accepted')->whereColumn('i.sender_id', 'n.recipient_id')->whereColumn('i.recipient_id', 'n.actor_id');
                            });
                        });
                    });
                })->orWhere(function (Builder $source): void {
                    $source->where('n.source_type', 'photo')->whereExists(function (Builder $row): void {
                        $row->selectRaw('1')->from('member_photo_access_requests as p')->whereColumn('p.id', 'n.source_id')->where(function (Builder $pair): void {
                            $pair->where(function (Builder $received): void {
                                $received->where('n.event', 'photo_requested')->whereColumn('p.owner_id', 'n.recipient_id')->whereColumn('p.requester_id', 'n.actor_id');
                            })->orWhere(function (Builder $decided): void {
                                $decided->whereIn('n.event', ['photo_approved', 'photo_declined'])->whereColumn('p.requester_id', 'n.recipient_id')->whereColumn('p.owner_id', 'n.actor_id');
                            });
                        });
                    });
                })->orWhere(function (Builder $source): void {
                    $source->where('n.source_type', 'identity')->whereExists(function (Builder $row): void {
                        $row->selectRaw('1')->from('identity_verifications as v')->whereColumn('v.id', 'n.source_id')->whereColumn('v.user_id', 'n.recipient_id');
                    });
                })->orWhere(function (Builder $source): void {
                    $source->where('n.source_type', 'profile_photo')->whereExists(function (Builder $row): void {
                        $row->selectRaw('1')->from('member_profile_photos as p')->whereColumn('p.id', 'n.source_id')->whereColumn('p.user_id', 'n.recipient_id');
                    });
                });
        });

        return $query;
    }

    public function actionRequired(Builder $query): Builder
    {
        return $query->where(function (Builder $query): void {
            $query->where(function (Builder $interest): void {
                $interest->where('n.event', 'interest_received')->whereExists(function (Builder $row): void {
                    $row->selectRaw('1')->from('member_interest_requests as i')->whereColumn('i.id', 'n.source_id')->where('i.status', 'pending');
                });
            })->orWhere(function (Builder $photo): void {
                $photo->where('n.event', 'photo_requested')->whereExists(function (Builder $row): void {
                    $row->selectRaw('1')->from('member_photo_access_requests as p')->whereColumn('p.id', 'n.source_id')->where('p.status', 'pending');
                });
            })->orWhere(function (Builder $identity): void {
                $identity->where('n.event', 'identity_resubmission')->whereExists(function (Builder $row): void {
                    $row->selectRaw('1')->from('identity_verifications as v')->whereColumn('v.id', 'n.source_id')->where('v.status', 'resubmission');
                });
            });
        });
    }

    public function actionCompleted(Builder $query): Builder
    {
        return $query->where(function (Builder $query): void {
            $query->whereIn('n.event', ['interest_accepted', 'photo_approved', 'photo_declined', 'identity_approved', 'identity_rejected', 'photo_review_approved', 'photo_review_rejected'])
                ->orWhere(function (Builder $identity): void {
                    $identity->where('n.event', 'identity_resubmission')->whereExists(function (Builder $row): void {
                        $row->selectRaw('1')->from('identity_verifications as v')->whereColumn('v.id', 'n.source_id')->where('v.status', '!=', 'resubmission');
                    });
                })
                ->orWhere(function (Builder $interest): void {
                    $interest->where('n.event', 'interest_received')->whereExists(function (Builder $row): void {
                        $row->selectRaw('1')->from('member_interest_requests as i')->whereColumn('i.id', 'n.source_id')->where('i.status', '!=', 'pending');
                    });
                })->orWhere(function (Builder $photo): void {
                    $photo->where('n.event', 'photo_requested')->whereExists(function (Builder $row): void {
                        $row->selectRaw('1')->from('member_photo_access_requests as p')->whereColumn('p.id', 'n.source_id')->where('p.status', '!=', 'pending');
                    });
                });
        });
    }
}
