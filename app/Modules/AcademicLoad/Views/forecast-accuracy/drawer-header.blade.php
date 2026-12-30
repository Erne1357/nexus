{{-- El encabezado de un drawer de la pantalla: `$id`, `$title` (HTML ya escapado) y `$subtitle`; la X lo cierra. --}}
<x-core::drawer-header :id="$id" :title="new \Illuminate\Support\HtmlString($title)" :subtitle="$subtitle ?? null" />
