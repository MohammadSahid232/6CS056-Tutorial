console.log("tasks.js loaded");

const modal = document.getElementById("task-modal");
const modalTitle = modal.querySelector(".modal-header h2");
const modalBody = modal.querySelector(".modal-body");

async function openDeleteModal(button) {
    const id = button.dataset.id;
    modalTitle.textContent = "Confirm Deletion?";
    modalBody.innerHTML = "<p>Loading...</p>";
    modal.classList.add("open");

    try {
        const response = await fetch(`/tasks/${id}/delete`, {
            headers: {
                "X-Requested-With": "XMLHttpRequest",
            },
        });
        if (!response.ok) throw new Error("Could not load content");
        const deleteForm = await response.text();
        modalBody.innerHTML = deleteForm;
    } catch {
        modalBody.innerHTML = "Failed to load content";
    }
}

document.addEventListener("click", (e) => {
    if (
        e.target.closest(".modal-close, [data-modal-close]") ||
        e.target === modal
    ) {
        modal.classList.remove("open");
    }
});

async function confirmDelete(button) {
    const id = button.dataset.id;
    const form = document.getElementById("delete-confirmation");
    const token = form.querySelector('input[name="_token"]').value;

    button.disabled = true;
    button.textContent = "Deleting...";

    try {
        const response = await fetch(`/tasks/${id}`, {
            method: "DELETE",
            headers: {
                "X-CSRF-TOKEN": token,
                "X-Requested-With": "XMLHttpRequest",
                Accept: "application/json",
            },
        });

        if (!response.ok) {
            throw new Error(`Request failed with status ${response.status}`);
        }

        // Remove the task from the page and close the modal
        document
            .querySelector(`tbody button[data-id="${id}"]`)
            ?.closest("tr")
            .remove();
        modal.classList.remove("open");
    } catch (error) {
        console.error(error);
        alert("Could not delete the task. Please try again.");
    } finally {
        button.disabled = false;
        button.textContent = "Yes, Delete";
    }
}

// Get the search element in JS
const searchInput = document.getElementById("search");

let controller = null;
let timeoutId;

// Add event listener for input event and attach the searchTaskRequest function to the event
searchInput.addEventListener("input", () => {
    clearTimeout(timeoutId);
    timeoutId = setTimeout(searchTaskRequest, 300);
});

// The function to implement the actual search
async function searchTaskRequest() {
    if (controller) controller.abort();
    controller = new AbortController();

    const searchTerm = searchInput.value;
    const params = new URLSearchParams({ search: searchTerm });
    const options = {
        headers: {
            Accept: "application/json",
            "X-Requested-With": "XMLHttpRequest",
            // CSRF token and content type not needed on GET Requests
        },
        signal: controller.signal,
    };

    try {
        const response = await fetch(`/tasks?${params}`, options);
        if (!response.ok) {
            throw new Error(`Server responded with: ${response.status}`);
        }
        const tasks = await response.json();
        renderTable(tasks);
    } catch (error) {
        if (error.name !== "AbortError") {
            console.log("Error occurred");
        }
    }
}

// Render the parsed JSON into the UI
function renderTable(tasks) {
    const tbody = document.querySelector("table tbody");
    const hasOwnerColumn = Array.from(
        document.querySelectorAll("table thead th")
    ).some((th) => th.textContent.trim() === "Owner");
    const colSpan = hasOwnerColumn ? 5 : 4;

    tbody.innerHTML = "";

    // Empty state
    if (tasks.length === 0) {
        tbody.innerHTML = `
            <tr>
                <td colspan="${colSpan}">
                    <div class="empty-state">
                        <h3>No tasks found</h3>
                        <p>Try a different search term.</p>
                    </div>
                </td>
            </tr>
        `;
        return;
    }

    tasks.forEach((task) => {
        const statusLabel = formatStatus(task.status);
        const dueDate = task.due_date ? formatDate(task.due_date) : "Not set";
        const ownerCell = hasOwnerColumn
            ? `<td>${escapeHtml(task.user?.name ?? "Unassigned")}</td>`
            : "";

        const row = document.createElement("tr");
        row.innerHTML = `
            <td><strong>${escapeHtml(task.title)}</strong></td>
            ${ownerCell}
            <td>
                <span class="badge badge-${escapeHtml(task.status)}">
                    ${escapeHtml(statusLabel)}
                </span>
            </td>
            <td>${dueDate}</td>
            <td>
                <div class="actions">
                    <a href="/tasks/${task.id}" class="btn btn-outline">View</a>
                    <a href="/tasks/${task.id}/edit" class="btn btn-secondary">Edit</a>
                    <button class="btn btn-danger" data-id="${task.id}" onclick="openDeleteModal(this)">
                        Delete
                    </button>
                </div>
            </td>
        `;
        tbody.appendChild(row);
    });
}

// "in_progress" -> "In progress" (matches ucfirst(str_replace('_', ' ', ...)))
function formatStatus(status) {
    const text = status.replace(/_/g, " ");
    return text.charAt(0).toUpperCase() + text.slice(1);
}

// "2026-11-30" -> "Nov 30, 2026" (matches format('M d, Y'))
function formatDate(dateString) {
    return new Date(dateString).toLocaleDateString("en-US", {
        month: "short",
        day: "2-digit",
        year: "numeric",
    });
}

// Prevent XSS, since task titles are user-provided
function escapeHtml(value) {
    const div = document.createElement("div");
    div.textContent = value ?? "";
    return div.innerHTML;
}
