{{-- asks, leaves the service and then triggers "left" on the button, so that the page can update itself --}}
<script>
    $(document).on('click', '.btn-leave', function () {
        var button = $(this);
        if (!confirm('Möchtest du dich wirklich aus dem Dienst am ' + button.attr('date') + ' Uhr austragen?')) {
            return;
        }
        button.prop('disabled', true);

        $.ajax({
            type: "POST",
            url: '/position/'+button.attr('positionid')+'/leave',
            headers: {
                'X-CSRF-TOKEN': '{{ csrf_token() }}'
            },
            success : function(){
                showNotification("alert-success", "Du bist ausgetragen", "top", "center", "", "");
                button.trigger('left');
            },
            error : function(){
                button.prop('disabled', false);
                showNotification("alert-warning", "Austragen nicht möglich. Bitte lade die Seite neu.", "top", "center", "", "");
            }
        });
    });
</script>
