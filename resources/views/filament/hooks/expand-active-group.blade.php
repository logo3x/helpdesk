{{-- Abre el grupo del menú lateral que contiene la página activa.
     Filament guarda los grupos colapsados en localStorage; sin esto, al entrar
     a una página de un grupo cerrado (p. ej. Configuración > Respaldos) no se
     veía qué opción estaba activa. --}}
<script>
    (() => {
        const expandActiveGroup = () => {
            const store = window.Alpine?.store('sidebar');
            const group = document.querySelector('.fi-sidebar-group.fi-active');

            if (! store || ! group || ! Array.isArray(store.collapsedGroups)) {
                return;
            }

            const label = group.dataset.groupLabel;

            if (store.groupIsCollapsed(label)) {
                store.toggleCollapsedGroup(label);
            }
        };

        document.addEventListener('alpine:initialized', expandActiveGroup);
        document.addEventListener('livewire:navigated', () => requestAnimationFrame(expandActiveGroup));
    })();
</script>
