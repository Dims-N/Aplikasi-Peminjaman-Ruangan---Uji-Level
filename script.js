document.addEventListener("DOMContentLoaded", () => {
  // DOM Elements
  const sidebar = document.getElementById("sidebar")
  const mainContent = document.getElementById("main-content")
  const sidebarToggle = document.getElementById("sidebar-toggle")
  const mobileMenuButton = document.getElementById("mobile-menu-button")
  const mobileOverlay = document.getElementById("mobile-overlay")
  const bookingSearch = document.getElementById("booking-search")
  const bookingsTableBody = document.getElementById("bookings-table-body")
  const filterButtons = document.querySelectorAll(".filter-btn")
  const statusItems = document.querySelectorAll(".status-item")
  const animateElements = document.querySelectorAll(".animate-fade-in")

  // Initialize animations
  setTimeout(() => {
    animateElements.forEach((element, index) => {
      setTimeout(() => {
        element.style.opacity = "1"
      }, 100 * index)
    })
  }, 100)

  // Toggle sidebar on desktop
  if (sidebarToggle) {
    sidebarToggle.addEventListener("click", () => {
      sidebar.classList.toggle("collapsed")
      mainContent.classList.toggle("expanded")
    })
  }

  // Toggle sidebar on mobile
  if (mobileMenuButton) {
    mobileMenuButton.addEventListener("click", () => {
      sidebar.classList.toggle("mobile-hidden")
      mobileOverlay.classList.toggle("active")

      // Toggle icon
      const icon = mobileMenuButton.querySelector("i")
      if (icon.classList.contains("fa-bars")) {
        icon.classList.remove("fa-bars")
        icon.classList.add("fa-times")
      } else {
        icon.classList.remove("fa-times")
        icon.classList.add("fa-bars")
      }
    })
  }

  // Close sidebar when clicking overlay
  if (mobileOverlay) {
    mobileOverlay.addEventListener("click", () => {
      sidebar.classList.add("mobile-hidden")
      mobileOverlay.classList.remove("active")

      // Reset icon
      const icon = mobileMenuButton.querySelector("i")
      icon.classList.remove("fa-times")
      icon.classList.add("fa-bars")
    })
  }

  // Initialize sidebar state based on screen size
  function initSidebar() {
    if (window.innerWidth < 768) {
      sidebar.classList.add("mobile-hidden")
      mainContent.classList.remove("expanded")
      mainContent.classList.add("full-width")
    } else {
      sidebar.classList.remove("mobile-hidden")
      mainContent.classList.remove("full-width")

      // Reset mobile menu button icon
      if (mobileMenuButton) {
        const icon = mobileMenuButton.querySelector("i")
        icon.classList.remove("fa-times")
        icon.classList.add("fa-bars")
      }

      // Hide mobile overlay
      if (mobileOverlay) {
        mobileOverlay.classList.remove("active")
      }
    }
  }

  // Call on load
  initSidebar()

  // Call on resize
  window.addEventListener("resize", initSidebar)

  // Search functionality for bookings table
  if (bookingSearch && bookingsTableBody) {
    bookingSearch.addEventListener("input", function () {
      const searchTerm = this.value.toLowerCase()
      const rows = bookingsTableBody.querySelectorAll("tr")

      rows.forEach((row) => {
        const text = row.textContent.toLowerCase()
        if (text.includes(searchTerm)) {
          row.style.display = ""
        } else {
          row.style.display = "none"
        }
      })
    })
  }

  // Filter functionality for status items
  filterButtons.forEach((button) => {
    button.addEventListener("click", function () {
      // Update active state
      filterButtons.forEach((btn) => btn.classList.remove("active"))
      this.classList.add("active")

      // Filter items
      const filter = this.getAttribute("data-filter")

      statusItems.forEach((item) => {
        if (filter === "all" || item.getAttribute("data-status") === filter) {
          item.style.display = ""
        } else {
          item.style.display = "none"
        }
      })
    })
  })
})
    