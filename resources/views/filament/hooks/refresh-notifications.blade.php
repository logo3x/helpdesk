{{-- Mantiene al día la campanita de notificaciones. Filament la revisa cada
     30 s, pero el navegador casi detiene esa revisión cuando la pestaña no
     está a la vista; por eso los agentes tenían que recargar la página.
     Aquí se pide la revisión al volver a la pestaña o a la ventana, y una
     vez por minuto mientras está en segundo plano. --}}
<script>
    (() => {
        if (window.__helpdeskNotificationsRefresh) {
            return;
        }

        window.__helpdeskNotificationsRefresh = true;

        const refresh = () => window.Livewire?.dispatch('databaseNotificationsSent');

        document.addEventListener('visibilitychange', () => {
            if (! document.hidden) {
                refresh();
            }
        });

        window.addEventListener('focus', refresh);

        setInterval(() => {
            if (document.hidden) {
                refresh();
            }
        }, 60000);
    })();
</script>
