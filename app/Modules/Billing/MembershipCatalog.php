<?php

namespace App\Modules\Billing;

/** Server-side source of membership prices. Clients never submit an amount. */
final class MembershipCatalog
{
    public const PLANS = ['basic', 'standard', 'premium'];

    /** @return array<string, array<int, int>> plan => [months => total in PKR minor units] */
    public function options(): array
    {
        $plans = config('membership.plans', []);
        $options = [];
        foreach (self::PLANS as $plan) {
            $monthly = (int) ($plans[$plan]['monthly_pkr'] ?? 0);
            if ($monthly > 0) {
                $options[$plan] = [1 => $monthly * 100];
            }
        }
        if (isset($options['premium'])) {
            foreach (config('membership.premium_duration_pkr', []) as $months => $pkr) {
                if ((int) $months > 0 && (int) $pkr > 0) {
                    $options['premium'][(int) $months] = (int) $pkr * 100;
                }
            }
            ksort($options['premium']);
        }

        return $options;
    }

    /**
     * Every plan for public display, Free first: monthly price, duration prices, features and the features added over the previous plan.
     *
     * @return list<array{code: string, monthly_minor: int, durations: array<int, int>, features: list<string>, added: list<string>, previous: ?string}>
     */
    public function publicPlans(): array
    {
        $options = $this->options();
        $plans = [];
        $previous = null;
        foreach (array_merge(['free'], self::PLANS) as $code) {
            if ($code !== 'free' && ! isset($options[$code])) {
                continue;
            }
            $features = array_values((array) config('membership.plans.'.$code.'.features', []));
            $plans[] = [
                'code' => $code,
                'monthly_minor' => $code === 'free' ? 0 : $options[$code][1] ?? reset($options[$code]),
                'durations' => $code === 'free' ? [] : $options[$code],
                'features' => $features,
                'added' => $previous ? array_values(array_diff($features, $previous['features'])) : $features,
                'previous' => $previous['code'] ?? null,
            ];
            $previous = end($plans);
        }

        return $plans;
    }

    public function price(string $plan, int $months): ?int
    {
        return $this->options()[$plan][$months] ?? null;
    }

    public static function rank(string $plan): int
    {
        return (int) array_search($plan, self::PLANS, true);
    }
}
