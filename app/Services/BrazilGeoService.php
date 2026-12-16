<?php

namespace App\Services;

use App\Models\City;
use App\Models\State;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class BrazilGeoService
{
    public function __construct(
        private readonly SettingService $settings,
    ) {}

    /**
     * @return array{states: int, cities: int, populations: int}
     */
    public function syncFromIbge(): array
    {
        $statesCount = $this->syncStates();
        $citiesCount = $this->syncCities();
        $populations = $this->syncPopulations();

        return [
            'states' => $statesCount,
            'cities' => $citiesCount,
            'populations' => $populations,
        ];
    }

    public function syncStates(): int
    {
        $response = Http::timeout(60)
            ->retry(3, 1500)
            ->get(config('garimpo.ibge.states_url'));

        $response->throw();

        $count = 0;
        foreach ($response->json() ?? [] as $row) {
            State::query()->updateOrCreate(
                ['ibge_code' => (int) $row['id']],
                [
                    'uf' => strtoupper((string) $row['sigla']),
                    'name' => (string) $row['nome'],
                ],
            );
            $count++;
        }

        return $count;
    }

    public function syncCities(): int
    {
        $response = Http::timeout(120)
            ->retry(3, 2000)
            ->get(config('garimpo.ibge.cities_url'));

        $response->throw();

        $states = State::query()->get()->keyBy('ibge_code');
        $capitals = config('garimpo.ibge.capitals', []);
        $dddByCapital = config('garimpo.ibge.ddd_by_capital', []);
        $count = 0;

        foreach (array_chunk($response->json() ?? [], 500) as $chunk) {
            foreach ($chunk as $row) {
                $stateIbge = (int) data_get($row, 'microrregiao.mesorregiao.UF.id', data_get($row, 'UF.id'));
                if (! $stateIbge) {
                    $stateIbge = (int) data_get($row, 'regiao-imediata.regiao-intermediaria.UF.id');
                }

                $state = $states->get($stateIbge);
                if (! $state) {
                    continue;
                }

                $name = (string) $row['nome'];
                $isCapital = ($capitals[$state->uf] ?? null) === $name;
                $ddd = $isCapital ? ($dddByCapital[$name] ?? null) : null;

                City::query()->updateOrCreate(
                    ['ibge_code' => (int) $row['id']],
                    [
                        'state_id' => $state->id,
                        'name' => $name,
                        'is_capital' => $isCapital,
                        'ddd' => $ddd,
                    ],
                );
                $count++;
            }
        }

        return $count;
    }

    public function syncPopulations(): int
    {
        try {
            $response = Http::timeout(180)
                ->retry(2, 2000)
                ->get(config('garimpo.ibge.population_url'));

            if (! $response->successful()) {
                Log::warning('IBGE population API failed', ['status' => $response->status()]);

                return 0;
            }

            $updated = 0;
            $results = data_get($response->json(), '0.resultados.0.series', []);

            foreach ($results as $series) {
                $ibge = (int) data_get($series, 'localidade.id');
                $values = data_get($series, 'serie', []);
                $population = (int) (end($values) ?: 0);

                if ($ibge && $population > 0) {
                    $updated += City::query()->where('ibge_code', $ibge)->update(['population' => $population]);
                }
            }

            return $updated;
        } catch (\Throwable $e) {
            Log::warning('Falha ao sincronizar população IBGE: '.$e->getMessage());

            return 0;
        }
    }

    /**
     * @return list<string>
     */
    public function searchDistricts(City $city): array
    {
        if (! $city->needsDistrictSplit()) {
            return [''];
        }

        $map = config('brazil_districts.cities', []);
        $districts = $map[$city->name] ?? config('brazil_districts.generic', ['Centro']);

        return array_values(array_unique(array_merge([''], $districts)));
    }
}
