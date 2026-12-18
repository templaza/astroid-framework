jQuery(function($){
    $('.astroid-clear-cache').on('click', function (e){
        e.preventDefault();
        var $this   =   $(this);
        var token   =   $this.data('token') ? '&' + encodeURIComponent($this.data('token')) + '=1' : '';
        $.ajax({
            url: "index.php?option=com_ajax&astroid=clear-cache" + token,
            beforeSend: function(){
                $this.find('.icon-refresh').addClass('icon-spin');
            },
            success: function (response) {
                if (response.status === 'success') {
                    $.notify(Joomla.JText._('MOD_ASTROID_SYSTEM_MESSAGES_CACHE'), "success");
                    $.ajax({
                        url: "index.php?option=com_ajax&astroid=clear-joomla-cache" + token,
                        success: function (response) {
                            if (response.status === 'success') {
                                $.notify(Joomla.JText._('MOD_ASTROID_MESSAGE_JOOMLA_CACHE'), "success");
                                $this.find('.icon-refresh').removeClass('icon-spin');
                            }
                        }
                    });
                }
            }
        });
    });
});
