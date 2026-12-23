{{-- Toetsen, totaalprijs en kopieerknop van het paneel; voor een bestaande en een telefonische aanvraag --}}
<script>
    (function () {
        var paneel = document.getElementById('paneel');
        // Bij foute invoer naar het eerste foute veld, anders naar de kop van het paneel
        (paneel.querySelector('[aria-invalid]') || paneel.querySelector('h2')).focus();
        document.addEventListener('keydown', function (e) {
            if (e.key === 'Escape') { paneel.querySelector('.paneel-sluit').click(); }
        });

        var form = document.getElementById('proposalForm');
        if (form) {
            var cents = function (id) {
                var v = (document.getElementById(id).value || '').replace(/[€\s]/g, '').replace(',', '.');
                return /^\d+(\.\d{1,2})?$/.test(v) ? Math.round(parseFloat(v) * 100) : null;
            };
            var euro = function (c) {
                return '€ ' + (c / 100).toFixed(2).replace('.', ',').replace(/\B(?=(\d{3})+(?!\d))/g, '.');
            };
            var leeg = 'vul eerst een prijs in';
            var update = function () {
                var print = cents('price_print'), ship = cents('price_shipping');
                document.getElementById('totalShipping').textContent = print === null || ship === null ? leeg : euro(print + ship);
                document.getElementById('totalPickup').textContent = print === null ? leeg : euro(print);
            };
            var binding = document.getElementById('binding_type'), side = document.getElementById('print_side');
            var syncSide = function () {
                if (binding.value === 'booklet') { side.value = 'double'; side.disabled = true; } else { side.disabled = false; }
            };
            ['price_print', 'price_shipping'].forEach(function (id) { document.getElementById(id).addEventListener('input', update); });
            binding.addEventListener('change', syncSide);

            // Wie met een half ingevuld voorstel weggaat, krijgt eerst een vraag van de browser
            var gewijzigd = false;
            form.addEventListener('input', function () { gewijzigd = true; });
            window.addEventListener('beforeunload', function (e) { if (gewijzigd) { e.preventDefault(); } });

            // Een uitgeschakeld veld gaat niet mee; de server zet een boekje toch op dubbelzijdig
            form.addEventListener('submit', function () { side.disabled = false; gewijzigd = false; });
            update();
            syncSide();
        }

        var copy = document.getElementById('copyUrl');
        if (copy) {
            copy.addEventListener('click', function () {
                var input = document.getElementById('quoteUrl');
                input.select();
                (navigator.clipboard ? navigator.clipboard.writeText(input.value) : Promise.reject()).then(
                    function () { copy.textContent = 'Gekopieerd'; },
                    function () { document.execCommand('copy'); copy.textContent = 'Gekopieerd'; }
                );
            });
        }
    })();
</script>
