<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>{{ $plan->title }}</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <style>
        @import url('https://fonts.googleapis.com/css2?family=Inter:wght@400;600;700;900&display=swap');

        body {
            font-family: 'Inter', -apple-system, sans-serif;
            font-size: 8.5pt;
            line-height: 1.3;
        }

        @page { size: letter portrait; margin: 0; }

        .page-break-after { page-break-after: always; break-after: page; }
        .page-break-before { page-break-before: always; break-before: page; }
        .no-break { page-break-inside: avoid; break-inside: avoid; }

        .icon-breakfast { color: #fbbf24; }
        .icon-lunch { color: #3b82f6; }
        .icon-snack { color: #10b981; }
        .icon-dinner { color: #8b5cf6; }
    </style>
</head>
<body class="bg-white">

    {{-- ═══════════════════════════════════════════════════════════════
        COVER PAGE - BAUHAUS DESIGN
    ═══════════════════════════════════════════════════════════════ --}}
    <section class="h-screen relative bg-white overflow-hidden page-break-after" style="background: linear-gradient(135deg, #fefefe 0%, #f8f9fa 100%);">

        {{-- Bauhaus Geometric Shapes --}}
        <div class="absolute inset-0 pointer-events-none">
            {{-- Large Cyan Circle (Top Left) --}}
            <div class="absolute -top-20 -left-20 w-64 h-64 rounded-full opacity-25" style="background: #06b6d4;"></div>

            {{-- Medium Light Blue Circle (Bottom Right) --}}
            <div class="absolute bottom-10 right-10 w-40 h-40 rounded-full opacity-20" style="background: #38bdf8;"></div>

            {{-- Small Cyan Circle Accent (Center Right) --}}
            <div class="absolute top-1/3 right-20 w-16 h-16 rounded-full opacity-30" style="background: #0ea5e9;"></div>

            {{-- Yellow Square (Top Right) --}}
            <div class="absolute top-32 right-32 w-24 h-24 rotate-12 opacity-25" style="background: #fbbf24;"></div>

            {{-- Red Rectangle (Bottom Left) --}}
            <div class="absolute bottom-32 left-16 w-32 h-12 -rotate-6 opacity-25" style="background: #ef4444;"></div>

            {{-- Diagonal Black Line --}}
            <div class="absolute top-1/4 left-0 w-full h-1 -rotate-12 opacity-20" style="background: #000;"></div>

            {{-- Small Sky Blue Square --}}
            <div class="absolute top-1/2 left-1/4 w-12 h-12 rotate-45 opacity-25" style="background: #7dd3fc;"></div>
        </div>

        {{-- Main Content --}}
        <div class="relative h-full flex flex-col justify-center px-16 py-12">

            {{-- Header with Logo/Brand --}}
            <div class="mb-12">
                @if($doctor && $doctor->logo_path && file_exists(storage_path('app/public/' . $doctor->logo_path)))
                    <img src="{{ storage_path('app/public/' . $doctor->logo_path) }}" class="h-16 mb-4" alt="Logo">
                @else
                    <div class="text-3xl font-black tracking-[0.4em]" style="color: #0e7490;">EXCLIE</div>
                @endif
            </div>

            {{-- Main Title - Bauhaus Typography --}}
            <div class="mb-16">
                <h1 class="text-7xl font-black leading-none mb-3" style="color: #0f172a; letter-spacing: -0.02em;">
                    PLAN
                </h1>
                <h2 class="text-5xl font-black leading-none" style="color: #06b6d4; letter-spacing: -0.01em;">
                    NUTRICIONAL
                </h2>
                <div class="mt-4 flex items-center gap-3">
                    <div class="h-1 w-20" style="background: #0ea5e9;"></div>
                    <p class="text-sm font-bold uppercase tracking-widest" style="color: #64748b;">7 Días</p>
                </div>
            </div>

            {{-- Patient Information Block --}}
            <div class="mb-10 bg-white rounded-2xl shadow-lg p-8 max-w-2xl border-l-8" style="border-color: #06b6d4;">
                <div class="text-xs font-bold uppercase tracking-wider mb-3" style="color: #64748b;">Paciente</div>
                <div class="text-3xl font-black mb-4" style="color: #0f172a; letter-spacing: -0.01em;">
                    {{ $patient ? $patient->first_name . ' ' . $patient->paternal_last_name . ' ' . ($patient->maternal_last_name ?? '') : 'N/A' }}
                </div>

                <div class="grid grid-cols-3 gap-4 text-sm">
                    @if($age)
                    <div>
                        <div class="text-xs font-semibold uppercase tracking-wide" style="color: #94a3b8;">Edad</div>
                        <div class="text-2xl font-bold" style="color: #0ea5e9;">{{ $age }}</div>
                        <div class="text-xs" style="color: #64748b;">años</div>
                    </div>
                    @endif

                    @if($weight)
                    <div>
                        <div class="text-xs font-semibold uppercase tracking-wide" style="color: #94a3b8;">Peso</div>
                        <div class="text-2xl font-bold" style="color: #0ea5e9;">{{ $weight }}</div>
                        <div class="text-xs" style="color: #64748b;">kg</div>
                    </div>
                    @endif

                    <div>
                        <div class="text-xs font-semibold uppercase tracking-wide" style="color: #94a3b8;">Período</div>
                        <div class="text-xs font-bold mt-1" style="color: #0f172a;">
                            {{ $plan->starts_on->format('d/m/Y') }}
                        </div>
                        <div class="text-xs font-bold" style="color: #0f172a;">
                            {{ $plan->ends_on->format('d/m/Y') }}
                        </div>
                    </div>
                </div>
            </div>

            {{-- Doctor Information Block --}}
            @if($doctor)
            <div class="bg-gradient-to-r from-slate-50 to-transparent rounded-xl p-6 max-w-xl border-l-4" style="border-color: #0ea5e9;">
                <div class="text-xs font-bold uppercase tracking-wider mb-2" style="color: #64748b;">Elaborado por</div>
                <div class="text-xl font-black mb-1" style="color: #0f172a;">{{ $doctor->name }}</div>
                @if($doctor->professional_license)
                    <div class="text-xs font-semibold" style="color: #64748b;">
                        Cédula Profesional: {{ $doctor->professional_license }}
                    </div>
                @endif
                @if($doctor->email)
                    <div class="text-xs mt-2" style="color: #64748b;">{{ $doctor->email }}</div>
                @endif
            </div>
            @endif

            {{-- Footer Badge --}}
            <div class="absolute bottom-10 left-16">
                <div class="inline-flex items-center gap-2 bg-white rounded-full px-4 py-2 shadow-md">
                    <div class="w-2 h-2 rounded-full" style="background: #0ea5e9;"></div>
                    <span class="text-[10px] font-bold uppercase tracking-wider" style="color: #64748b;">
                        Nutrición Inteligente
                    </span>
                </div>
            </div>
        </div>
    </section>

    {{-- ═══════════════════════════════════════════════════════════════
        DAILY PAGES (NO HEADER - Direct Day Title)
    ═══════════════════════════════════════════════════════════════ --}}
    @foreach($days as $dayIndex => $day)
        @php
            $dayTotals = ['kcal' => 0, 'protein' => 0, 'carbs' => 0, 'fat' => 0];
            $dayNum = str_pad($loop->iteration, 2, '0', STR_PAD_LEFT);
            $mealLabels = ['desayuno' => 'Desayuno', 'colacion1' => 'Snack', 'comida' => 'Comida', 'colacion2' => 'Snack', 'cena' => 'Cena'];
            $mealIcons = ['desayuno' => 'icon-breakfast', 'colacion1' => 'icon-snack', 'comida' => 'icon-lunch', 'colacion2' => 'icon-snack', 'cena' => 'icon-dinner'];

            // Random Bauhaus colors palette (more colorful)
            $colorPalettes = [
                ['#06b6d4', '#fbbf24', '#f472b6', '#a78bfa'],  // Cyan, Yellow, Pink, Purple
                ['#0ea5e9', '#fb923c', '#34d399', '#c084fc'],  // Sky, Orange, Green, Violet
                ['#38bdf8', '#facc15', '#f87171', '#818cf8'],  // Light Blue, Yellow, Red, Indigo
                ['#22d3ee', '#fde047', '#fb7185', '#a855f7'],  // Cyan, Light Yellow, Rose, Purple
                ['#06b6d4', '#fcd34d', '#ec4899', '#8b5cf6'],  // Cyan, Amber, Pink, Purple
                ['#0284c7', '#f59e0b', '#10b981', '#6366f1'],  // Blue, Amber, Emerald, Indigo
                ['#7dd3fc', '#fbbf24', '#ef4444', '#a78bfa'],  // Sky, Yellow, Red, Purple
            ];

            $dayColors = $colorPalettes[$loop->iteration % count($colorPalettes)];
        @endphp

        <div class="relative overflow-hidden {{ !$loop->first ? 'page-break-before' : '' }}">
            {{-- Bauhaus Geometric Background (Different per page) --}}
            <div class="absolute inset-0 pointer-events-none">
                @if($loop->iteration == 1)
                    {{-- Day 1: Large circles pattern --}}
                    <div class="absolute -top-10 -right-10 w-48 h-48 rounded-full opacity-25" style="background: {{ $dayColors[0] }};"></div>
                    <div class="absolute bottom-20 left-10 w-32 h-32 rounded-full opacity-30" style="background: {{ $dayColors[1] }};"></div>
                    <div class="absolute top-1/3 left-1/4 w-20 h-20 rounded-full opacity-20" style="background: {{ $dayColors[2] }};"></div>

                @elseif($loop->iteration == 2)
                    {{-- Day 2: Squares and rectangles --}}
                    <div class="absolute top-10 right-20 w-40 h-40 rotate-12 opacity-25" style="background: {{ $dayColors[0] }};"></div>
                    <div class="absolute bottom-10 left-10 w-28 h-16 -rotate-6 opacity-30" style="background: {{ $dayColors[1] }};"></div>
                    <div class="absolute top-1/2 right-10 w-16 h-16 rotate-45 opacity-25" style="background: {{ $dayColors[2] }};"></div>

                @elseif($loop->iteration == 3)
                    {{-- Day 3: Mixed shapes --}}
                    <div class="absolute top-0 left-0 w-36 h-36 rounded-full opacity-25" style="background: {{ $dayColors[0] }};"></div>
                    <div class="absolute bottom-0 right-20 w-32 h-32 rotate-12 opacity-25" style="background: {{ $dayColors[1] }};"></div>
                    <div class="absolute top-1/3 right-1/4 w-24 h-24 rounded-full opacity-20" style="background: {{ $dayColors[3] }};"></div>

                @elseif($loop->iteration == 4)
                    {{-- Day 4: Diagonal pattern --}}
                    <div class="absolute -top-10 right-1/4 w-40 h-40 rounded-full opacity-25" style="background: {{ $dayColors[0] }};"></div>
                    <div class="absolute bottom-1/4 left-0 w-28 h-28 rotate-45 opacity-30" style="background: {{ $dayColors[1] }};"></div>
                    <div class="absolute top-1/2 right-10 w-20 h-20 rounded-full opacity-25" style="background: {{ $dayColors[2] }};"></div>

                @elseif($loop->iteration == 5)
                    {{-- Day 5: Large shapes on edges --}}
                    <div class="absolute -bottom-10 -left-10 w-52 h-52 rounded-full opacity-25" style="background: {{ $dayColors[0] }};"></div>
                    <div class="absolute top-10 right-0 w-36 h-20 -rotate-12 opacity-30" style="background: {{ $dayColors[1] }};"></div>
                    <div class="absolute top-1/3 left-1/3 w-16 h-16 rotate-45 opacity-20" style="background: {{ $dayColors[2] }};"></div>

                @elseif($loop->iteration == 6)
                    {{-- Day 6: Scattered small shapes --}}
                    <div class="absolute top-20 right-10 w-24 h-24 rounded-full opacity-25" style="background: {{ $dayColors[0] }};"></div>
                    <div class="absolute bottom-20 left-20 w-28 h-28 rotate-12 opacity-30" style="background: {{ $dayColors[1] }};"></div>
                    <div class="absolute top-1/2 right-1/3 w-20 h-20 rounded-full opacity-25" style="background: {{ $dayColors[2] }};"></div>
                    <div class="absolute bottom-1/3 left-1/2 w-16 h-16 rotate-45 opacity-20" style="background: {{ $dayColors[3] }};"></div>

                @else
                    {{-- Day 7: Asymmetric pattern --}}
                    <div class="absolute top-0 left-1/3 w-44 h-44 rounded-full opacity-25" style="background: {{ $dayColors[0] }};"></div>
                    <div class="absolute bottom-10 right-10 w-32 h-16 rotate-6 opacity-30" style="background: {{ $dayColors[1] }};"></div>
                    <div class="absolute top-2/3 left-10 w-20 h-20 rounded-full opacity-25" style="background: {{ $dayColors[2] }};"></div>
                @endif
            </div>

            {{-- Content wrapper --}}
            <div class="relative p-10">

            {{-- DAY TITLE (NO DATE - Timeless) --}}
            <div class="no-break mb-6">
                <div class="flex items-baseline gap-3 mb-3">
                    <div class="text-6xl font-black text-slate-200 leading-none">{{ $dayNum }}</div>
                    <h2 class="text-2xl font-bold tracking-wider uppercase text-slate-900">{{ $day['day'] ?? 'DÍA ' . $loop->iteration }}</h2>
                </div>
                <hr class="border-t-2 border-slate-900 mb-5">
            </div>

            {{-- MEALS (Ultra-Compact Horizontal Cards) --}}
            <div class="space-y-3">
                @foreach($day['meals'] ?? [] as $meal)
                    @php
                        $kcal = $meal['total_kcal'] ?? 0;
                        $prot = $meal['total_protein_g'] ?? 0;
                        $carbs = $meal['total_carbs_g'] ?? 0;
                        $fat = $meal['total_fat_g'] ?? 0;

                        $dayTotals['kcal'] += $kcal;
                        $dayTotals['protein'] += $prot;
                        $dayTotals['carbs'] += $carbs;
                        $dayTotals['fat'] += $fat;

                        $ingredientStr = collect($meal['ingredients'] ?? [])
                            ->map(fn($i) => $i['name'])
                            ->implode(', ');

                        $instructions = $meal['instructions'] ?? '';
                        $mealIcon = $mealIcons[$meal['meal_code'] ?? ''] ?? 'icon-snack';
                    @endphp

                    {{-- HORIZONTAL CARD: Icon (15%) | Content (65%) | Macros (20%) --}}
                    <div class="grid grid-cols-12 gap-3 border border-slate-200 rounded-lg p-3 shadow-sm no-break">

                        {{-- Icon/Image + Time --}}
                        <div class="col-span-2 flex flex-col items-center justify-center">
                            @if(!empty($meal['image_url']))
                                {{-- Real AI-generated image --}}
                                <img src="{{ public_path(ltrim($meal['image_url'], '/')) }}"
                                     alt="{{ $meal['recipe_name'] ?? '' }}"
                                     class="w-16 h-16 object-cover rounded-lg mb-1 shadow">
                            @else
                                {{-- Fallback SVG icon --}}
                                <svg class="w-10 h-10 {{ $mealIcon }}" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="1.5">
                                    <circle cx="12" cy="12" r="8"/>
                                    <path d="M8 12 L12 15 L16 12" stroke-linecap="round"/>
                                </svg>
                            @endif
                            <div class="text-[9px] font-bold text-slate-400 uppercase mt-1">
                                @php
                                    $time = $meal['scheduled_time'] ?? '';
                                    if ($time) {
                                        try {
                                            $formatted = \Carbon\Carbon::parse($time)->format('h:i A');
                                            echo $formatted;
                                        } catch (\Exception $e) {
                                            echo $time;
                                        }
                                    }
                                @endphp
                            </div>
                        </div>

                        {{-- Content --}}
                        <div class="col-span-7">
                            <div class="flex items-baseline gap-2 mb-1">
                                <h3 class="text-xs font-bold uppercase tracking-wide text-slate-900 leading-tight">{{ $meal['recipe_name'] ?? 'Sin receta' }}</h3>
                                <span class="text-[8px] font-semibold text-slate-500 uppercase">{{ $mealLabels[$meal['meal_code'] ?? ''] ?? '' }}</span>
                            </div>
                            <p class="text-[9px] text-slate-600 mb-1 leading-snug">{{ $ingredientStr }}</p>
                            @if($instructions)
                                <div class="text-[8px] text-slate-500 leading-snug">
                                    {{ Str::limit(str_replace(["\n", "\r"], ' ', $instructions), 140) }}
                                </div>
                            @endif
                        </div>

                        {{-- Macros --}}
                        <div class="col-span-3 flex flex-col justify-center space-y-1">
                            <div class="bg-slate-900 text-white px-2 py-0.5 rounded text-[9px] font-bold text-center">{{ round($kcal) }} kcal</div>
                            <div class="bg-blue-50 text-blue-700 px-2 py-0.5 rounded text-[8px] font-semibold text-center">{{ round($prot) }}g prot</div>
                            <div class="bg-yellow-50 text-yellow-700 px-2 py-0.5 rounded text-[8px] font-semibold text-center">{{ round($carbs) }}g carbs</div>
                            <div class="bg-pink-50 text-pink-700 px-2 py-0.5 rounded text-[8px] font-semibold text-center">{{ round($fat) }}g grasa</div>
                        </div>
                    </div>
                @endforeach
            </div>

            {{-- Day Totals --}}
            <div class="bg-slate-900 text-white px-4 py-2 mt-5 rounded text-[10px] font-bold flex justify-around no-break">
                <span>TOTAL: {{ round($dayTotals['kcal']) }} kcal</span>
                <span>•</span>
                <span>{{ round($dayTotals['protein']) }}g prot</span>
                <span>•</span>
                <span>{{ round($dayTotals['carbs']) }}g carbs</span>
                <span>•</span>
                <span>{{ round($dayTotals['fat']) }}g grasa</span>
            </div>
            </div> {{-- Close content wrapper --}}
        </div> {{-- Close relative container with background --}}
    @endforeach

    {{-- ═══════════════════════════════════════════════════════════════
        SHOPPING LIST (3-Column Grid - Clean Data)
    ═══════════════════════════════════════════════════════════════ --}}
    @if(!empty($shoppingList))
        @php
            $familyColors = [
                'Proteínas' => ['border' => 'border-red-600', 'bg' => 'bg-red-50'],
                'Cereales'  => ['border' => 'border-amber-600', 'bg' => 'bg-amber-50'],
                'Verduras'  => ['border' => 'border-green-600', 'bg' => 'bg-green-50'],
                'Frutas'    => ['border' => 'border-orange-600', 'bg' => 'bg-orange-50'],
                'Grasas'    => ['border' => 'border-purple-600', 'bg' => 'bg-purple-50'],
                'Lácteos'   => ['border' => 'border-cyan-600', 'bg' => 'bg-cyan-50'],
            ];
        @endphp

        <div class="relative overflow-hidden page-break-before">
            {{-- Bauhaus Geometric Background for Shopping List --}}
            <div class="absolute inset-0 pointer-events-none">
                <div class="absolute top-10 right-10 w-48 h-48 rounded-full opacity-25" style="background: #10b981;"></div>
                <div class="absolute bottom-20 left-10 w-36 h-36 rotate-12 opacity-25" style="background: #f59e0b;"></div>
                <div class="absolute top-1/2 left-1/3 w-28 h-28 rounded-full opacity-20" style="background: #3b82f6;"></div>
                <div class="absolute bottom-10 right-1/3 w-20 h-20 rotate-45 opacity-30" style="background: #ec4899;"></div>
            </div>

            {{-- Content wrapper --}}
            <div class="relative p-10">
            <h2 class="text-3xl font-bold tracking-wider uppercase text-slate-900 pb-2 border-b-4 border-slate-900 mb-6">Lista de Compras</h2>

            <div class="grid grid-cols-3 gap-5">
                @foreach($shoppingList as $family => $items)
                    @php
                        $colors = $familyColors[$family] ?? ['border' => 'border-slate-600', 'bg' => 'bg-slate-50'];
                    @endphp
                    <div class="no-break">
                        <div class="text-[10px] font-bold uppercase tracking-wide text-slate-900 border-l-4 {{ $colors['border'] }} pl-2 py-1 mb-2 {{ $colors['bg'] }}">
                            {{ $family }}
                        </div>
                        <div class="space-y-1">
                            @foreach($items as $item)
                                <div class="flex items-start gap-1.5 text-[9px] py-0.5">
                                    <div class="w-3 h-3 border-2 border-slate-300 rounded flex-shrink-0 mt-0.5"></div>
                                    <div class="flex-1 text-slate-700 leading-tight">
                                        {{ $item['name'] }} <span class="font-bold text-slate-900">({{ $item['total_grams'] }}{{ $item['unit'] }})</span>
                                    </div>
                                </div>
                            @endforeach
                        </div>
                    </div>
                @endforeach
            </div>

            {{-- Footer --}}
            <div class="mt-12 pt-3 border-t border-slate-200 text-center text-[8px] text-slate-400">
                <div><strong class="text-slate-600">Generado {{ now()->format('d/m/Y H:i') }}</strong></div>
                <div class="mt-1">Plan con asistencia IA. Validar con profesional.</div>
                <div class="mt-2">Powered by <strong class="text-slate-600">EXCLIE</strong></div>
            </div>
            </div> {{-- Close content wrapper --}}
        </div> {{-- Close relative container with background --}}
    @endif

</body>
</html>
