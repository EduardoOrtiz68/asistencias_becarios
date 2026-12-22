//this is for activate the loading state when sending data to the server
let activeLoadingRequests = 0;
function setLoadingState(shouldShow) {
    const loadingElement = document.getElementById('loading');
    if (!loadingElement) return;

    if (shouldShow) {
        activeLoadingRequests += 1;
        loadingElement.style.display = 'block';
    } else {
        activeLoadingRequests = Math.max(0, activeLoadingRequests - 1);
        if (activeLoadingRequests === 0) {
            loadingElement.style.display = 'none';
        }
    }
}


//this function is for sending data to the server using fetch API 
// and handling errors and loading state
async function sendDataToServer(url, data = {}, method = 'POST', loading = true) {
    //if the user wants to show the loading state, we will set it to true
    const useLoading = Boolean(loading);
    if (useLoading) {
        setLoadingState(true);
    }


    try {
        const fetchOptions = {
            method,
            headers: {
                'Content-Type': 'application/json'
            }
        };

        // A body must not be sent in GET or HEAD requests.
        if (method.toUpperCase() !== 'GET' && method.toUpperCase() !== 'HEAD') {
            fetchOptions.body = JSON.stringify(data);
        }

        const response = await fetch(url, fetchOptions);

        // try create a JSON
        let payload = null;
        try {
            payload = await response.json();
        } catch {
            payload = null;
        }

        //get the answer of the server and check if is ok, if not return an error message
        if (!response.ok) {
            return payload ?? {
                status: 'error',
                data: {},
                message: `Error HTTP ${response.status}`,
                error: response.statusText || 'HTTP_ERROR'
            };
        }

        //here we check if the payload is an object, if not return an error message
        if (!payload || typeof payload !== 'object') {
            return {
                status: 'error',
                data: {},
                message: 'La respuesta del servidor no es un JSON válido',
                error: 'INVALID_JSON'
            };
        }

        return payload;
    } catch (err) {
        // Error de red, timeout, CORS, etc.
        return {
            status: 'error',
            data: {},
            message: 'No se pudo comunicar con el servidor',
            error: err instanceof Error ? err.message : String(err)
        };
    } finally {
        // here will hide the loading state if the user wants to show it
        if (useLoading) {
            setLoadingState(false);
        }
    }
}

async function sendFormToServer(form_id, url, method = 'POST', loading=true) {
    const form=document.getElementById(form_id);
    if(!form){
        console.error(`Form with id ${form_id} not found`);
        return;
    }

    return await sendDataToServer(url, Object.fromEntries(new FormData(form)), method, loading);
}

