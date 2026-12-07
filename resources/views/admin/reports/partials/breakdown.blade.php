{{--
    A small "by X" table for the report: label, count, kg; and a total row
    that is the sum of the rows (BB-21). Receives $title, $header, $rows, $total.
--}}
<x-card :title="$title" :padding="false">
    @if ($rows === [])
        <p class="px-6 pb-5 text-ink-muted">Belum ada pengiriman dalam periode ini.</p>
    @else
        <x-data-table :headers="[$header, ['label' => 'Pengiriman', 'align' => 'right'], ['label' => 'Jumlah', 'align' => 'right']]">
            @foreach ($rows as $row)
                <tr>
                    <td>{{ $row['label'] }}</td>
                    <td class="text-right">{{ $row['count'] }}</td>
                    <td class="text-right whitespace-nowrap">{{ kg($row['qty_kg']) }}</td>
                </tr>
            @endforeach
            <tr class="font-bold">
                <td data-label="Total"><span class="max-md:hidden">Total</span></td>
                <td class="text-right">{{ $total['count'] }}</td>
                <td class="text-right whitespace-nowrap">{{ kg($total['qty_kg']) }}</td>
            </tr>
        </x-data-table>
    @endif
</x-card>
