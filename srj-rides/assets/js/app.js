document.addEventListener("DOMContentLoaded", function () {

    console.log("SRJ RIDE application loaded.");

    const roleSelect = document.getElementById("role");
    const driverFields = document.getElementById("driver-fields");
    const plateNumber = document.getElementById("plate_number");

    function updateRegistrationFields() {

        if (!roleSelect || !driverFields) {
            return;
        }

        const isDriver = roleSelect.value === "DRIVER";

        driverFields.classList.toggle("hidden", !isDriver);

        if (plateNumber) {
            plateNumber.required = isDriver;
        }
    }

    if (roleSelect) {
        roleSelect.addEventListener("change", updateRegistrationFields);
        updateRegistrationFields();
    }

});