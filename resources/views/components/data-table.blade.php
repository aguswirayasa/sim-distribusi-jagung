{{--
    <x-data-table :headers="['Pesanan', 'Pelanggan', ['label' => 'Jumlah', 'align' => 'right'], 'Status']">
        @foreach ($orders as $order)
            <tr>
                <td class="font-bold">{{ $order->code }}</td>
                ...
                <td class="text-right">{{ kg($order->qty_kg) }}</td>
            </tr>
        @endforeach
    </x-data-table>

    Desktop: a normal table (muted header, horizontal dividers). Below md each row
    becomes a stacked card; every <td> is labelled with its column header (filled in
    automatically, or set your own data-label="..."). :stack="false" keeps a
    horizontally scrolling table on mobile instead.
--}}
@props(['headers' => [], 'stack' => true])

@php
    $stacked = implode(' ', [
        'max-md:block',
        'max-md:[&_thead]:sr-only',
        'max-md:[&_tbody]:block max-md:[&_tbody]:space-y-3',
        'max-md:[&_tr]:block max-md:[&_tr]:rounded-lg max-md:[&_tr]:border max-md:[&_tr]:border-line max-md:[&_tr]:bg-surface max-md:[&_tr]:px-4 max-md:[&_tr]:py-2',
        'max-md:[&_td]:flex max-md:[&_td]:items-center max-md:[&_td]:justify-between max-md:[&_td]:gap-4 max-md:[&_td]:border-0 max-md:[&_td]:px-0 max-md:[&_td]:py-1.5 max-md:[&_td]:text-right max-md:[&_td]:whitespace-normal',
        'max-md:[&_td]:before:shrink-0 max-md:[&_td]:before:text-left max-md:[&_td]:before:text-xs max-md:[&_td]:before:font-bold max-md:[&_td]:before:text-ink-muted max-md:[&_td]:before:content-[attr(data-label)]',
    ]);
@endphp

<div {{ $attributes->class(['min-w-0', 'overflow-x-auto' => ! $stack, 'md:overflow-x-auto max-md:p-4' => $stack]) }}>
    <table
        @class(['data-table', $stacked => $stack])
        @if ($stack)
            x-data
            x-init="
                const labels = [...$el.querySelectorAll('thead th')].map(th => th.textContent.trim());
                $el.querySelectorAll('tbody tr').forEach(tr => [...tr.children].forEach((td, i) => {
                    if (! td.hasAttribute('data-label') && labels[i]) td.setAttribute('data-label', labels[i]);
                }));
            "
        @endif
    >
        @if ($headers)
            <thead>
                <tr>
                    @foreach ($headers as $header)
                        @php($header = is_array($header) ? $header : ['label' => $header])
                        <th scope="col" @class(['text-right!' => ($header['align'] ?? null) === 'right'])>{{ $header['label'] }}</th>
                    @endforeach
                </tr>
            </thead>
        @endif
        <tbody class="tabular">
            {{ $slot }}
        </tbody>
    </table>
</div>
