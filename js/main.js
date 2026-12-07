const sidebar = document.getElementById("sidebar");
const menuBtn = document.getElementById("menuBtn");
const backdrop = document.getElementById("backdrop");
const mobileQuery = window.matchMedia("(max-width: 768px)");
const content = document.getElementById("content");
const pages = document.querySelectorAll(".page");

function showPage(id) {
    pages.forEach(function (page) {
        page.classList.toggle("active", page.id === id);
    });
    content.scrollTop = 0;
}

function setSidebar(open) {
    sidebar.classList.toggle("collapsed", !open);
    menuBtn.setAttribute("aria-expanded", String(open));
}
menuBtn.addEventListener("click", function () {
    setSidebar(sidebar.classList.contains("collapsed"));
});
backdrop.addEventListener("click", function () {
    setSidebar(false);
});

setSidebar(!mobileQuery.matches);
mobileQuery.addEventListener("change", function (e) {
    setSidebar(!e.matches);
});

function goToPage(id) {
    const link = document.querySelector('.sidebar a[data-page="' + id + '"]');
    if (!link) return;

    document.querySelector(".sidebar a.active").classList.remove("active");
    link.classList.add("active");
    showPage(id);

    if (mobileQuery.matches) setSidebar(false);
}

document.querySelectorAll(".sidebar a").forEach(function (link) {
    link.addEventListener("click", function (e) {
        const id = link.dataset.page;
        if (!id) return;

        e.preventDefault();
        goToPage(id);
    });
});

document.querySelectorAll("[data-goto]").forEach(function (btn) {
    btn.addEventListener("click", function () {
        goToPage(btn.dataset.goto);
    });
});

function renderCalendars() {
    const today = new Date();
    const year = today.getFullYear();
    const month = today.getMonth();
    const firstDay = new Date(year, month, 1).getDay();
    const lastDate = new Date(year, month + 1, 0).getDate();
    const title = today.toLocaleDateString("en-US", { month: "long", year: "numeric" });

    let html = "";
    for (let i = 0; i < firstDay; i++) html += '<div class="empty"></div>';
    for (let day = 1; day <= lastDate; day++) {
        html += '<div class="' + (day === today.getDate() ? "today" : "") + '">' + day + "</div>";
    }

    document.querySelectorAll("[data-calendar]").forEach(function (cal) {
        cal.querySelector("[data-month-year]").textContent = title;
        cal.querySelector("[data-calendar-dates]").innerHTML = html;
    });
}
renderCalendars();
