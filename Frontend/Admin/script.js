// script.js
document.addEventListener('DOMContentLoaded', () => {
    const menuItems = document.querySelectorAll('.menu-item');

    // Get the current page's filename
    const currentPage = window.location.pathname.split('/').pop();

    menuItems.forEach(item => {
        const link = item.querySelector('a');
        if (link && link.getAttribute('href') === currentPage) {
            item.classList.add('active');
        } else {
            item.classList.remove('active'); // Ensure other items don't have 'active' class
        }

        // Add click event listener to update active class instantly
        link.addEventListener('click', (event) => {
            // Remove active from all
            menuItems.forEach(i => i.classList.remove('active'));
            // Add active to the clicked item
            item.classList.add('active');
            // Allow default link behavior (navigating to the new page)
        });
    });
});
 // Function to filter the table based on date and search input
function filterTable(inputElement) {
    const searchValue = inputElement.value.toLowerCase();
    const tableId = inputElement.dataset.table;
    const table = document.getElementById(tableId);

    if (!table) return;

    const rows = table.getElementsByTagName('tbody')[0].getElementsByTagName('tr');

    for (let i = 0; i < rows.length; i++) {
        const rowText = rows[i].innerText.toLowerCase();
        if (rowText.includes(searchValue)) {
            rows[i].style.display = '';
        } else {
            rows[i].style.display = 'none';
        }
    }
}
        function filterTable() {
            // Get input elements
            const orderDate = document.getElementById('orderDate').value;
            const searchInput = document.getElementById('searchInput').value.toLowerCase();
            const table = document.getElementById('orderTable');
            // If vendorCommissionTable is provided, use it instead
        
            const tr = table.getElementsByTagName('tbody')[0].getElementsByTagName('tr');

            // Iterate through all table rows, hide those that don't match the search criteria
            for (let i = 0; i < tr.length; i++) {
                const dateCell = tr[i].getElementsByTagName('td')[4]; // Date column (index 4)
                const rowText = tr[i].innerText.toLowerCase(); // Entire row text

                // Get date text from cell and format it if necessary
                let rowDate = dateCell ? dateCell.textContent.trim() : '';
                // Convert date format from DD-MMM-YYYY to YYYY-MM-DD for consistent comparison
                // Assumes table data is in YYYY-MM-DD or DD-MMM-YYYY
                if (rowDate.includes('-') && rowDate.split('-')[0].length === 2 && rowDate.split('-')[2].length === 4) {
                    const parts = rowDate.split('-');
                    const monthMap = {
                        'jan': '01', 'feb': '02', 'mar': '03', 'apr': '04', 'may': '05', 'jun': '06',
                        'jul': '07', 'aug': '08', 'sep': '09', 'oct': '10', 'nov': '11', 'dec': '12'
                    };
                    const month = monthMap[parts[1].toLowerCase()];
                    if (month) {
                        rowDate = `${parts[2]}-${month}-${parts[0]}`;
                    }
                }

                const dateMatch = (orderDate === '' || rowDate === orderDate);
                const searchMatch = (searchInput === '' || rowText.includes(searchInput));

                // Display row if it matches date criteria AND search criteria
                if (dateMatch && searchMatch) {
                    tr[i].style.display = ''; // Show row
                } else {
                    tr[i].style.display = 'none'; // Hide row
                }
            }
        }

        // Call filterTable when the page loads to apply initial filter
        document.addEventListener('DOMContentLoaded', filterTable);

        // Function to update the status of an order
    function updateStatus(button) {
      const row = button.closest("tr");
      const select = row.querySelector("select");
      const noteCell = row.querySelector(".note");

      const newStatus = select.value;
      alert("Status dikemas kini ke: " + newStatus);

      // Update the note as an example
      if (newStatus === "Resolved") {
        noteCell.textContent = "Isu telah diselesaikan";
      } else if (newStatus === "Closed") {
        noteCell.textContent = "Aduan ditutup";
      } else if (newStatus === "In Progress") {
        noteCell.textContent = "Sedang disiasat";
      } else {
        noteCell.textContent = "-";
      }
    }
        