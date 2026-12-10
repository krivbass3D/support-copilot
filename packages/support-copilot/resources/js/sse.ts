export interface StreamEvent {
    event: string;
    /** Parsed JSON; its shape depends on the event. */
    data: any;
}

/** Parses a text/event-stream body into {event, data} objects (data is JSON). */
export async function* events(stream: ReadableStream<BufferSource>): AsyncGenerator<StreamEvent> {
    const reader = stream.pipeThrough(new TextDecoderStream()).getReader();
    let buffer = '';
    for (;;) {
        const { value, done } = await reader.read();
        if (done) break;
        buffer += value.replace(/\r\n/g, '\n');
        let index;
        while ((index = buffer.indexOf('\n\n')) !== -1) {
            const block = buffer.slice(0, index);
            buffer = buffer.slice(index + 2);
            let event = 'message';
            const data: string[] = [];
            for (const line of block.split('\n')) {
                if (line.startsWith('event:')) event = line.slice(6).trim();
                else if (line.startsWith('data:')) data.push(line.slice(5).trimStart());
            }
            if (data.length === 0) continue;
            try {
                yield { event, data: JSON.parse(data.join('\n')) };
            } catch {
                // ignore malformed events
            }
        }
    }
}
