$(document).ready(function() {
    "use strict";

    // AOS Animations Initialization
    AOS.init({
        duration: 800,
        once: true,
        offset: 100
    });

    // Year for Footer Copyright
    $('#currentYear').text(new Date().getFullYear());

    // Smooth scrolling for all anchor links
    $('a[href*="#"]').not('[href="#"]').not('[href="#0"]').click(function(event) {
        if (location.pathname.replace(/^\//, '') === this.pathname.replace(/^\//, '') && location.hostname === this.hostname) {
            let target = $(this.hash);
            target = target.length ? target : $('[name=' + this.hash.slice(1) + ']');
            if (target.length) {
                event.preventDefault();
                $('html, body').animate({
                    scrollTop: target.offset().top - 70
                }, 800);
            }
        }
    });

    // Navbar behavior on scroll
    $(window).scroll(function() {
        const scrollPosition = $(this).scrollTop();
        
        // Navbar shrink effect
        if (scrollPosition > 100) {
            $('#mainNav').addClass('navbar-shrink');
        } else {
            $('#mainNav').removeClass('navbar-shrink');
        }
        
        // Back to top button visibility
        if (scrollPosition > 300) {
            $('.back-to-top').addClass('active');
        } else {
            $('.back-to-top').removeClass('active');
        }
    });
    
    // Mobile menu behavior
    $('.navbar-toggler').click(function() {
        if(!$('#mainNav').hasClass('navbar-shrink')) {
            $('#mainNav').addClass('navbar-shrink');
        }
    });
    
    // Close mobile menu on link click
    $('.navbar-nav .nav-link').click(function() {
        $('.navbar-collapse').collapse('hide');
    });

    // Project filtering
    $('.filter-btn').click(function() {
        const value = $(this).attr('data-filter');
        
        // Add/remove active class
        $('.filter-btn').removeClass('active');
        $(this).addClass('active');
        
        if (value === 'all') {
            $('.project-item').show('500');
        } else {
            $('.project-item').not(`[data-category="${value}"]`).hide('500');
            $(`.project-item[data-category="${value}"]`).show('500');
        }
    });

    // Form validation and submission
    $('#contactForm').submit(async function(e) {
        e.preventDefault();
        
        // Clear previous validation state
        $(this).find('.is-invalid').removeClass('is-invalid');
        $(this).find('.invalid-feedback').empty();
        
        // Get form values
        const name = $('#name').val().trim();
        const email = $('#email').val().trim();
        const subject = $('#subject').val().trim();
        const message = $('#message').val().trim();
        
        // Basic validation
        let isValid = true;
        
        if (name === '') {
            $('#name').addClass('is-invalid');
            $('#name').siblings('.invalid-feedback').text('Por favor ingrese su nombre');
            isValid = false;
        }
        
        if (email === '') {
            $('#email').addClass('is-invalid');
            $('#email').siblings('.invalid-feedback').text('Por favor ingrese su email');
            isValid = false;
        } else if (!isValidEmail(email)) {
            $('#email').addClass('is-invalid');
            $('#email').siblings('.invalid-feedback').text('Por favor ingrese un email válido');
            isValid = false;
        }
        
        if (subject === '') {
            $('#subject').addClass('is-invalid');
            $('#subject').siblings('.invalid-feedback').text('Por favor ingrese un asunto');
            isValid = false;
        }
        
        if (message === '') {
            $('#message').addClass('is-invalid');
            $('#message').siblings('.invalid-feedback').text('Por favor ingrese un mensaje');
            isValid = false;
        }
        
        if (!isValid) {
            return;
        }

        const form = this;
        const submitButton = $('#submitButton');
        const originalText = submitButton.text();
        const feedback = $('#form-message-success');

        submitButton.text('Enviando...').prop('disabled', true);
        feedback.addClass('d-none');

        try {
            const response = await fetch(form.action, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json'
                },
                body: JSON.stringify({
                    nombre: name,
                    email: email,
                    asunto: subject,
                    mensaje: message,
                    website: $(form).find('[name="website"]').val() || ''
                })
            });

            let result;
            try {
                result = await response.json();
            } catch {
                throw new Error('El servidor devolvió una respuesta no válida.');
            }

            if (!response.ok || !result.success) {
                throw new Error(result.message || 'No se pudo enviar el mensaje.');
            }

            form.reset();
            feedback.removeClass('d-none alert-danger').addClass('alert-success').text(result.message);
        } catch (error) {
            const message = error instanceof Error
                ? error.message
                : 'Error de conexión. Inténtalo más tarde.';
            feedback.removeClass('d-none alert-success').addClass('alert-danger').text(message);
        } finally {
            submitButton.text(originalText).prop('disabled', false);
        }
    });
    
    // Email validation helper function
    function isValidEmail(email) {
        const regex = /^[^\s@]+@[^\s@]+\.[^\s@]+$/;
        return regex.test(email);
    }

});