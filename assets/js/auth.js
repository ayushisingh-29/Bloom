// Show or hide all password boxes on the page
const passwordFields = document.querySelectorAll(
  'input[name="password"], input[name="confirm"], input[name="current"], input[name="new"]',
);

document.getElementById("showPassword")?.addEventListener("change", (event) => {
  passwordFields.forEach((field) => {
    field.type = event.target.checked ? "text" : "password";
  });
});
