
// Initialize Google Map (This function will be called by the Google Maps API script)
function initMap() {
    // Check if the map element exists before initializing
    const mapElement = document.getElementById('map');
    if (mapElement) {
        // Coordinates for Durian Tunggal, Malacca, Malaysia (Approximate central point of UTeM)
        const utemLocation = { lat: 2.2965, lng: 102.3179 };

        const map = new google.maps.Map(mapElement, {
            zoom: 15, // A good zoom level to see the campus area
            center: utemLocation,
            disableDefaultUI: true // Removes default UI controls for a cleaner look
        });

        // Optional: Add a marker for the central location
        new google.maps.Marker({
            position: utemLocation,
            map: map,
            title: 'UTeM Campus'
        });
    } else {
        console.warn("Map element with ID 'map' not found. Google Map cannot be initialized.");
    }
}

document.addEventListener('DOMContentLoaded', function () {
    const statusToggleBtn = document.getElementById('statusToggleBtn');
    const statusText = document.getElementById('statusText');
    const offlineWarning = document.getElementById('offlineWarning');

    // Initialize status to offline
    let isOnline = false;

    // Function to update button and text appearance
    function updateStatusUI() {
        if (isOnline) {
            statusToggleBtn.classList.remove('offline');
            statusToggleBtn.classList.add('online');
            statusText.textContent = 'Online';
            statusText.classList.remove('offline');
            statusText.classList.add('online');
            offlineWarning.classList.add('hidden'); // Hide the offline warning
        } else {
            statusToggleBtn.classList.remove('online');
            statusToggleBtn.classList.add('offline');
            statusText.textContent = 'Offline';
            statusText.classList.remove('online');
            statusText.classList.add('offline');
            offlineWarning.classList.remove('hidden'); // Show the offline warning
        }
    }

    // Set initial state
    updateStatusUI();

    // Add click event listener
    statusToggleBtn.addEventListener('click', function () {
        isOnline = !isOnline; // Toggle the state
        updateStatusUI(); // Update the UI
        console.log('Rider is now: ' + (isOnline ? 'Online' : 'Offline'));
    });

    // Dynamically load Google Maps script (best practice for performance)
    // IMPORTANT: Replace 'YOUR_API_KEY' with your actual Google Maps API Key
    const googleMapsApiKey = 'YOUR_API_KEY'; 
    if (googleMapsApiKey === 'YOUR_API_KEY' || googleMapsApiKey === '') {
        console.warn("Google Maps API key is missing. Please replace 'YOUR_API_KEY' in the JavaScript code with your actual key to enable the map functionality.");
        const mapDiv = document.getElementById('map');
        if (mapDiv) {
            mapDiv.innerHTML = '<p style="text-align: center; color: #4b5563;">Google Map requires an API key. Please check the console.</p>';
        }
    } else {
        const script = document.createElement('script');
        script.src = `https://maps.googleapis.com/maps/api/js?key=${googleMapsApiKey}&callback=initMap`;
        script.async = true;
        script.defer = true;
        document.head.appendChild(script);
    }
});