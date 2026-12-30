/**
 * @package   Astroid Framework
 * @author    Astroid Framework Team https://astroidframe.work
 * @copyright Copyright (C) 2024 AstroidFrame.work.
 * @license https://www.gnu.org/licenses/gpl-3.0.html GNU/GPLv3 or Later
 */

(function ($) {
    // The Google Maps API is loaded with the async attribute, so it may not be ready yet when this script runs.
    function waitForMapsApi(timeout) {
        return new Promise(function (resolve, reject) {
            const start = Date.now();
            (function check() {
                if (window.google && window.google.maps && typeof window.google.maps.importLibrary === 'function') {
                    resolve(window.google.maps);
                } else if (Date.now() - start >= timeout) {
                    reject(new Error('Google Maps API failed to load'));
                } else {
                    setTimeout(check, 50);
                }
            })();
        });
    }

    $( document ).ready(function() {
        async function initMap(gmap, gdata) {
            await waitForMapsApi(30000);

            const { Map } = await google.maps.importLibrary("maps");
            const { AdvancedMarkerElement } = await google.maps.importLibrary("marker");

            const position = { lat: parseFloat(gdata.lat), lng: parseFloat(gdata.lng) };
            $(gmap).empty().removeClass('d-none');
            let map = new Map(gmap, {
                center: position,
                zoom: parseInt(gdata.zoom),
                mapTypeId: gdata.type,
                scrollwheel: parseInt(gdata.mousescroll) !== 0,
                disableDefaultUI: parseInt(gdata.show_controllers) !== 1,
                mapId: "DEMO_MAP_ID",
            });
            // The marker, positioned at Uluru
            const marker = new AdvancedMarkerElement({
                map: map,
                position: position,
                title: gdata.title,
            });

            if (gdata.infowindow !== '') {
                const infowindow = new google.maps.InfoWindow({
                    // The title is plain text; the text of the info window may hold HTML.
                    content: '<h5>'+String(gdata.title).replace(/</g, '&lt;').replace(/>/g, '&gt;')+'</h5>'+'<div>'+gdata.infowindow+'</div>',
                    ariaLabel: gdata.title,
                });

                // Add a click listener for each marker, and set up the info window.
                marker.addListener("click", () => {
                    infowindow.open({
                        anchor: marker,
                        map,
                    });
                });
            }

            if (gdata.locations.length) {
                gdata.locations.forEach(location => {
                    const _marker = new AdvancedMarkerElement({
                        map: map,
                        position: { lat: parseFloat(location.latitude), lng: parseFloat(location.longitude) },
                        title: location.address,
                    });

                    const _infowindow = new google.maps.InfoWindow({
                        content: location.address,
                        ariaLabel: location.address,
                    });

                    // Add a click listener for each marker, and set up the info window.
                    _marker.addListener("click", () => {
                        _infowindow.open({
                            anchor: _marker,
                            map,
                        });
                    });
                });
            }
        }
        Array.from(document.querySelectorAll('.as-gmap')).forEach(function(gmap) {
            initMap(gmap, JSON.parse($(gmap).text())).catch(function (error) {
                console.error(error);
            });
        });
    });
}(jQuery));